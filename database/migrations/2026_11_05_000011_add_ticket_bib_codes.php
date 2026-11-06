<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tickets', fn (Blueprint $table) => $table->string('bib_code', 2)->nullable());
        DB::statement("ALTER TABLE tickets ADD CONSTRAINT ticket_bib_code CHECK (bib_code IS NULL OR bib_code IN ('M1', 'M2', 'M5', 'F1', 'F2', 'F5'))");
        DB::table('tickets')->join('allocations', 'allocations.id', '=', 'tickets.allocation_id')
            ->select('tickets.id', 'tickets.private_data', 'allocations.activity_id')->orderBy('tickets.id')
            ->chunkById(100, function ($tickets) {
                foreach ($tickets as $ticket) {
                    $answers = json_decode(Crypt::decryptString($ticket->private_data), true, flags: JSON_THROW_ON_ERROR);
                    $gender = ['Laki-laki' => 'M', 'Perempuan' => 'F'][$answers['gender'] ?? ''] ?? null;
                    $category = [1 => '5', 2 => '2', 3 => '1'][$ticket->activity_id] ?? null;
                    if ($gender && $category) {
                        DB::table('tickets')->where('id', $ticket->id)->update(['bib_code' => $gender.$category]);
                    }
                }
            }, 'tickets.id', 'id');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE tickets DROP CONSTRAINT ticket_bib_code');
        Schema::table('tickets', fn (Blueprint $table) => $table->dropColumn('bib_code'));
    }
};
