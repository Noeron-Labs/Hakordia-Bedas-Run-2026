<?php

namespace Tests\Feature;

use App\Models\{Allocation, Identity, Institution, ParticipantType, Reservation, Ticket};
use App\Services\Registration;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Support\Str;
use Tests\Support\EventFixture;
use Tests\TestCase;

class ParticipantTypeMigrationTest extends TestCase
{
    use DatabaseMigrations, EventFixture;

    private function legacySchema(): object
    {
        $migration=require database_path('migrations/2026_11_01_000003_consolidate_participant_types.php');
        $migration->down();
        DB::table('participant_types')->delete();
        foreach (['General Participant','ASN Kabupaten Bandung','Inclusive Participant','Companion Participant'] as $i=>$name) {
            DB::table('participant_types')->insert(['id'=>$i+1,'name'=>$name,'activity_ids'=>json_encode($i<2?[1]:[2]),'active'=>true,'created_at'=>now(),'updated_at'=>now()]);
        }
        return $migration;
    }

    private function legacyFixture(): array
    {
        \App\Models\EventSetting::findOrFail(1)->update(['jersey_sizes'=>['S','M','L']]);
        $institution=Institution::create(['name'=>'Instansi Migrasi Sintetis','prefix'=>'05']);
        $batch=\App\Models\Batch::create(['name'=>'Batch Migrasi Sintetis','status'=>'open','opens_at'=>Registration::time()->subDay(),'closes_at'=>Registration::time()->addDay()]);
        $allocation=Allocation::create(['batch_id'=>$batch->id,'activity_id'=>1,'participant_type_id'=>1,'lane'=>'public','quota'=>20]);
        return [$institution,$batch,$allocation];
    }

    private function legacyHold($institution,$allocation,int $number,string $owner): Reservation
    {
        $identity=Identity::create(['nik_hmac'=>Registration::nikHash(str_pad((string)$number,16,'0',STR_PAD_LEFT)),'nik'=>str_pad((string)$number,16,'0',STR_PAD_LEFT)]);
        return Reservation::create(['id'=>(string)Str::uuid(),'identity_id'=>$identity->id,'allocation_id'=>$allocation->id,'institution_id'=>$institution->id,'owner_hash'=>hash('sha256',$owner),'whatsapp'=>'081234567890','status'=>'held','duration_minutes'=>10,'expires_at'=>Registration::time()->addMinutes(10)])->refresh();
    }

    public function test_merges_quota_and_preserves_ticket_qr_bib_expiry_and_references(): void
    {
        $migration=$this->legacySchema();
        [$i,$b,$first]=$this->legacyFixture();
        $first->update(['quota'=>1]);
        $second=Allocation::create(['batch_id'=>$b->id,'activity_id'=>1,'participant_type_id'=>2,'lane'=>'public','quota'=>2]);
        $internal=Allocation::create(['batch_id'=>$b->id,'activity_id'=>2,'participant_type_id'=>3,'lane'=>'internal','quota'=>7]);
        $r=$this->legacyHold($i,$second,1,'issued');
        $ticket=Ticket::create(['id'=>(string)Str::uuid(),'identity_id'=>$r->identity_id,'reservation_id'=>$r->id,'institution_id'=>$i->id,'allocation_id'=>$second->id,'bib'=>'05001','name'=>'Tiket Migrasi Sintetis','private_data'=>$this->answers(),'jersey_size'=>'M','access_hash'=>hash('sha256',str_repeat('a',64)),'access_token'=>str_repeat('a',64),'qr_hash'=>hash('sha256',str_repeat('b',64)),'qr_token'=>str_repeat('b',64),'consented_at'=>Registration::time(),'consent_version'=>'2026-11-01']);
        $r->update(['status'=>'converted']);$i->update(['last_bib'=>1]);
        $hold=$this->legacyHold($i,$second,2,'hold');
        $expiry=$hold->expires_at;
        $before=(array)DB::table('tickets')->where('id',$ticket->id)->first();unset($before['allocation_id']);
        $migration->up();
        $after=(array)DB::table('tickets')->where('id',$ticket->id)->first();unset($after['allocation_id']);
        $this->assertSame($before,$after);
        $this->assertSame(2,ParticipantType::count());
        $this->assertSame('Umum',ParticipantType::findOrFail($first->fresh()->participant_type_id)->name);
        $this->assertSame('Undangan',ParticipantType::findOrFail($internal->fresh()->participant_type_id)->name);
        $this->assertSame(3,$first->fresh()->quota);
        $this->assertSame(7,$internal->fresh()->quota);
        $this->assertSame(2,Allocation::count());
        $this->assertSame($first->id,$ticket->fresh()->allocation_id);
        $this->assertSame($first->id,$hold->fresh()->allocation_id);
        $this->assertTrue($expiry->equalTo($hold->fresh()->expires_at));
        $this->assertSame(['issued'=>1,'held'=>1,'pending' => 0, 'available'=>1],app(Registration::class)->counts($first->fresh()));
        $confirmed=$this->issue(app(Registration::class), $hold->id,'hold',$this->answers());
        $this->assertSame('05002',$confirmed->bib);
        $this->get('/tiket/'.$ticket->access_token)->assertOk();
    }

    public function test_inconsistent_old_capacity_rolls_back_entire_consolidation(): void
    {
        $migration=$this->legacySchema();
        [$i,$b,$first]=$this->legacyFixture();
        $first->update(['quota'=>0]);
        $hold=$this->legacyHold($i,$first,1,'hold');
        try {
            $migration->up();
            $this->fail('Kapasitas lama yang tidak konsisten diterima.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Kuota lama',$e->getMessage());
            $this->assertFalse(Schema::hasColumn('participant_types','code'));
            $this->assertSame(4,ParticipantType::count());
            $this->assertSame($first->id,$hold->fresh()->allocation_id);
        } finally {
            $first->update(['quota'=>1]);
            $migration->up();
        }
    }
}
