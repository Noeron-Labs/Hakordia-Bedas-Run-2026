<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            DB::table('event_settings')->where('id', 1)->lockForUpdate()->first();
            DB::statement('LOCK TABLE participant_types, allocations, reservations, tickets IN SHARE ROW EXCLUSIVE MODE');
            $types = DB::table('participant_types')->orderBy('id')->get()->keyBy('id');
            $allocations = DB::table('allocations')->orderBy('id')->get();
            if ($types->count() < 2 || $allocations->contains(fn ($a) => !in_array($a->lane, ['public', 'internal'], true))) {
                throw new RuntimeException('Jenis atau jalur lama tidak dikenali. Periksa data sebelum konsolidasi.');
            }
            $ids = ['public' => $types->keys()[0], 'internal' => $types->keys()[1]];
            $active = [];
            foreach ($ids as $lane => $id) {
                $active[$lane] = $allocations->where('lane', $lane)->every(fn ($a) => (bool) $types[$a->participant_type_id]->active);
            }
            Schema::table('participant_types', fn (Blueprint $table) => $table->string('code', 16)->nullable());
            $mapping = [];
            foreach ($allocations->groupBy(fn ($a) => $a->batch_id.':'.$a->activity_id.':'.$a->lane) as $group) {
                $target = $group->first();
                $sourceIds = $group->pluck('id')->all();
                $quota = (int) $group->sum('quota');
                $issued = DB::table('tickets')->whereIn('allocation_id', $sourceIds)->count();
                $held = DB::table('reservations')->whereIn('allocation_id', $sourceIds)->where('status', 'held')->whereRaw('expires_at > clock_timestamp()')->count();
                if ($quota < $issued + $held) {
                    throw new RuntimeException('Kuota lama lebih kecil dari tiket dan reservasi aktif. Konsolidasi dibatalkan.');
                }
                DB::table('reservations')->whereIn('allocation_id', $sourceIds)->update(['allocation_id' => $target->id]);
                DB::table('tickets')->whereIn('allocation_id', $sourceIds)->update(['allocation_id' => $target->id]);
                DB::table('allocations')->whereIn('id', $sourceIds)->where('id', '!=', $target->id)->delete();
                DB::table('allocations')->where('id', $target->id)->update(['participant_type_id' => $ids[$target->lane], 'quota' => $quota]);
                $mapping[] = ['sources' => $group->all(), 'target_id' => $target->id, 'quota' => $quota];
            }
            DB::table('participant_types')->whereNotIn('id', array_values($ids))->delete();
            foreach (['public' => 'Umum', 'internal' => 'Undangan'] as $code => $name) {
                DB::table('participant_types')->where('id', $ids[$code])->update(['code' => $code, 'name' => $name, 'activity_ids' => '[1,2,3]', 'active' => $active[$code]]);
            }
            DB::statement('ALTER TABLE participant_types ALTER COLUMN code SET NOT NULL');
            DB::statement('ALTER TABLE participant_types ADD CONSTRAINT participant_type_code_unique UNIQUE (code)');
            DB::statement('ALTER TABLE participant_types ADD CONSTRAINT participant_type_id_code_unique UNIQUE (id, code)');
            DB::statement("ALTER TABLE participant_types ADD CONSTRAINT participant_type_fixed CHECK ((code = 'public' AND name = 'Umum') OR (code = 'internal' AND name = 'Undangan'))");
            DB::statement('ALTER TABLE allocations ADD CONSTRAINT allocation_type_lane_foreign FOREIGN KEY (participant_type_id, lane) REFERENCES participant_types(id, code)');
            DB::table('audits')->insert(['user_id' => null, 'action' => 'participant_types.consolidated', 'subject' => '2026_11_01_000003', 'reason' => json_encode(['previous_types' => $types->values()->all(), 'allocations' => $mapping], JSON_THROW_ON_ERROR)]);
        });
    }

    public function down(): void
    {
        // shortcut: konsolidasi data tidak dapat dipisahkan otomatis, gunakan backup pra-migrasi bila perlu memulihkan jenis/alokasi lama.
        DB::statement('ALTER TABLE allocations DROP CONSTRAINT allocation_type_lane_foreign');
        DB::statement('ALTER TABLE participant_types DROP CONSTRAINT participant_type_fixed');
        DB::statement('ALTER TABLE participant_types DROP CONSTRAINT participant_type_id_code_unique');
        DB::statement('ALTER TABLE participant_types DROP CONSTRAINT participant_type_code_unique');
        Schema::table('participant_types', fn (Blueprint $table) => $table->dropColumn('code'));
    }
};
