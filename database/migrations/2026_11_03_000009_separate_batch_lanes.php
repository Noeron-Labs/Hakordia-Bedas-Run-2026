<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('batches', fn (Blueprint $t) => $t->string('lane')->nullable());
        foreach (DB::table('batches')->get(['id']) as $batch) {
            $lanes = DB::table('allocations')->where('batch_id', $batch->id)->pluck('lane')->merge(DB::table('invitations')->where('batch_id', $batch->id)->exists() ? ['internal'] : [])->unique()->values();
            if ($lanes->count() === 1) {
                DB::table('batches')->where('id', $batch->id)->update(['lane' => $lanes->first()]);
            }
        }
        DB::statement("ALTER TABLE batches ADD CONSTRAINT batch_lane CHECK (lane IS NULL OR lane IN ('public','internal'))");
    }

    public function down(): void
    {
        Schema::table('batches', fn (Blueprint $t) => $t->dropColumn('lane'));
    }
};
