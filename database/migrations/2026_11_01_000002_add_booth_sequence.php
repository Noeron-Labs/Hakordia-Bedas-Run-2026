<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE booth_entries ADD COLUMN sequence BIGINT GENERATED ALWAYS AS IDENTITY UNIQUE');
    }
    public function down(): void
    {
        DB::statement('ALTER TABLE booth_entries DROP COLUMN sequence');
    }
};
