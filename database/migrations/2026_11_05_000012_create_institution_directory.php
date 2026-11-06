<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('institutions', function (Blueprint $table) {
            $table->string('prefix', 8)->nullable()->change();
            $table->string('name_key', 512)->nullable()->unique();
        });
        $seen = [];
        foreach (DB::table('institutions')->orderBy('id')->get(['id', 'name']) as $institution) {
            $key = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $institution->name)), 'UTF-8');
            // Duplikat lama tetap menjadi riwayat; hanya entri pertama menjadi pilihan kanonis.
            if (! isset($seen[$key])) {
                DB::table('institutions')->where('id', $institution->id)->update(['name_key' => $key]);
                $seen[$key] = true;
            }
        }
    }

    public function down(): void
    {
        $unprefixed = DB::table('institutions')->whereNull('prefix')->exists();
        if ($unprefixed && ! app()->environment('testing')) {
            throw new RuntimeException('Master instansi sudah digunakan tanpa prefix. Pertahankan skema dan gunakan rilis kompatibel.');
        }
        Schema::table('institutions', fn (Blueprint $table) => $table->dropColumn('name_key'));
        if (! $unprefixed) {
            Schema::table('institutions', fn (Blueprint $table) => $table->string('prefix', 8)->nullable(false)->change());
        }
    }
};
