<?php

namespace Tests\Feature;

use App\Models\{Allocation, ParticipantType, Reservation, Ticket};
use App\Services\Registration;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\EventFixture;
use Tests\Support\ReadsSpreadsheet;
use Tests\TestCase;

class ParticipantTypesTest extends TestCase
{
    use DatabaseMigrations, EventFixture, ReadsSpreadsheet;

    public function test_only_two_fixed_types_have_the_agreed_activities(): void
    {
        $this->assertSame(['Umum','Undangan'], ParticipantType::orderBy('id')->pluck('name')->all());
        foreach (ParticipantType::all() as $type) $this->assertSame($type->code==='public'?[1]:[1,2,3], $type->activity_ids);
        $this->actingAs($this->admin())->get('/admin/jenis-peserta')->assertOk()->assertInertia(fn(Assert $p)=>$p->has('participant_types',2));
        $this->post('/admin/data/participant_types',['name'=>'Lainnya','active'=>true])->assertStatus(422);
        $public=ParticipantType::where('code','public')->firstOrFail();
        $this->put('/admin/data/participant_types/'.$public->id,['name'=>'VIP','active'=>true])->assertSessionHasErrors('name');
        $this->put('/admin/data/participant_types/'.$public->id,['activity_ids'=>[1],'active'=>true])->assertSessionHasErrors('activity_ids');
        $this->delete('/admin/data/participant_types/'.$public->id)->assertNotFound();
        $this->put('/admin/data/participant_types/'.$public->id,['active'=>false])->assertSessionHasNoErrors()->assertRedirect('/admin/jenis-peserta');
        $this->assertFalse($public->fresh()->active);
        $this->assertSame([1],$public->fresh()->activity_ids);
        try {
            DB::transaction(fn()=>DB::table('participant_types')->insert(['name'=>'VIP','code'=>'vip','activity_ids'=>'[1,2,3]']));
            $this->fail('Jenis ketiga diterima database.');
        } catch (QueryException) { $this->assertSame(2,ParticipantType::count()); }
    }

    public function test_public_only_allows_5k_and_invitation_access_stays_closed(): void
    {
        [$institution,$batch,$initial]=$this->fixture(1);
        $this->actingAs($this->admin());
        $n=1;
        foreach (ParticipantType::orderBy('id')->get() as $type) {
            foreach ([1,2,3] as $activity) {
                if ($type->code==='public' && $activity!==1) {
                    $this->post('/admin/data/allocations',['batch_id'=>$batch->id,'activity_id'=>$activity,'participant_type_id'=>$type->id,'quota'=>1])->assertSessionHasErrors('registration');
                    continue;
                }
                if (!($type->code==='public' && $activity===1)) {
                    $this->post('/admin/data/allocations',['batch_id'=>$batch->id,'activity_id'=>$activity,'participant_type_id'=>$type->id,'quota'=>1])
                        ->assertSessionHasNoErrors()->assertRedirect('/admin/alokasi');
                }
                $allocation=Allocation::where('batch_id',$batch->id)->where('activity_id',$activity)->where('participant_type_id',$type->id)->firstOrFail();
                $this->assertSame($type->code,$allocation->lane);
                if ($type->code==='public') {
                    $service=app(Registration::class);
                    $r=$service->reserve($this->input($institution,$allocation,$n),'owner'.$n);
                    $this->issue($service, $r->id,'owner'.$n,$this->answers());
                } else {
                    $this->post('/reservasi',[...$this->input($institution,$allocation,$n),'lane'=>'public','participant_type_id'=>1])
                        ->assertSessionHasErrors('registration');
                }
                $n++;
            }
        }
        $this->assertSame(4,Allocation::count());
        $this->assertSame(1,Ticket::count());
        $this->assertSame(0,Reservation::where('status','held')->count());
        $this->assertSame(['Umum'],collect(app(Registration::class)->options())->pluck('participant_type')->unique()->values()->all());
        $this->post('/admin/data/allocations',['batch_id'=>$batch->id,'activity_id'=>1,'participant_type_id'=>1,'quota'=>1,'lane'=>'internal'])->assertSessionHasErrors('lane');
    }
    public function test_public_confirmation_cannot_issue_ticket_for_an_invitation_hold(): void
    {
        [$institution,$batch,$public]=$this->fixture(1);
        $service=app(Registration::class);
        $hold=$service->reserve($this->input($institution,$public),'owner');
        $invitation=Allocation::create(['batch_id'=>$batch->id,'activity_id'=>1,'participant_type_id'=>ParticipantType::where('code','internal')->value('id'),'lane'=>'internal','quota'=>1]);
        $hold->update(['allocation_id'=>$invitation->id]);
        try {
            $this->issue($service, $hold->id,'owner',$this->answers());
            $this->fail('Konfirmasi publik menerbitkan tiket Undangan.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Undangan',$e->errors()['registration'][0]);
        }
        $this->assertSame(0,Ticket::count());
        $this->assertSame(0,$institution->fresh()->last_bib);
    }

    public function test_participant_filter_and_export_match_the_selected_type(): void
    {
        [$i,$batch,$public]=$this->fixture();
        $service=app(Registration::class);
        $regular=$this->issue($service, $service->reserve($this->input($i,$public,1),'regular')->id,'regular',[...$this->answers(),'name'=>'Peserta Umum Sintetis']);
        $invited=$this->issue($service, $service->reserve($this->input($i,$public,2),'invited')->id,'invited',[...$this->answers(),'name'=>'Peserta Undangan Sintetis']);
        $type=ParticipantType::where('code','internal')->firstOrFail();
        $allocation=Allocation::create(['batch_id'=>$batch->id,'activity_id'=>1,'participant_type_id'=>$type->id,'lane'=>'internal','quota'=>2]);
        DB::table('tickets')->where('id',$invited->id)->update(['allocation_id'=>$allocation->id]);
        DB::table('reservations')->where('id',$invited->reservation_id)->update(['allocation_id'=>$allocation->id]);
        $this->actingAs($this->admin())->get('/admin/peserta?lane=internal')
            ->assertOk()->assertInertia(fn(Assert $p)=>$p->has('tickets.data',1)->where('tickets.data.0.id',$invited->id));
        $book=$this->readSpreadsheet($this->get('/admin/peserta-ekspor?lane=internal')->assertOk()->streamedContent());
        $content=json_encode($book->getActiveSheet()->toArray());
        $this->assertStringContainsString($invited->name,$content);
        $this->assertStringNotContainsString($regular->name,$content);
        $book->disconnectWorksheets();
    }

}
