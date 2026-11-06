<?php

namespace App\Services;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ParticipantName
{
    public static function policy(): array
    {
        // shortcut: hanya gelar umum di awal/akhir, tambah pola jika panitia menemukan variasi baru.
        $degrees = ['phd', 'skom', 'mkom', 'sag', 'mag', 'spd', 'mpd', 'spdi', 'mpdi', 'ssos', 'msos', 'msi', 'spsi', 'mpsi', 'sked', 'skep', 'ners', 'mkep', 'skm', 'mkm', 'mkes', 'sfarm', 'mfarm', 'sik', 'sip', 'map', 'mip', 'se', 'me', 'sh', 'mh', 'st', 'mt', 'mm', 'mba', 'msc', 'amd', 'amdkeb', 'amdkep', 'strkom', 'strkep', 'strkeb', 'ak', 'ca', 'cpa'];

        // Ma dan Si juga bisa nama asli; singkatan pendek ini hanya dikenali jika bertitik.
        return [
            'prefix' => '^(?:prof|drs|dra|dr|hj|ir|apt)(?:\.\s*|\s+)',
            'initial' => '^h(?:\.\s*|\s+)',
            'suffix' => '(?:^|[\s,;]+)(?:'.implode('|', array_map(fn ($degree) => implode('[.\s]*', str_split($degree)), $degrees)).'|m\.\s*a|s\.\s*i|s\.\s*s|m\.\s*s)\.?[\s,;]*$',
            'title_message' => 'Nama masih mengandung gelar. Masukkan nama lengkap tanpa gelar, misalnya Rifqi Muhammad Hamzah.',
            'initial_message' => 'Periksa awalan H. Hapus jika gelar, atau konfirmasikan jika merupakan inisial nama asli.',
        ];
    }

    public static function inspect(string $name): array
    {
        $policy = self::policy();
        $suggestion = trim($name);
        $titles = false;
        $initial = false;
        do {
            $before = $suggestion;
            foreach (['prefix', 'initial', 'suffix'] as $part) {
                $suggestion = preg_replace('/'.$policy[$part].'/iu', '', $suggestion, -1, $count);
                if ($count) {
                    if ($part === 'initial') {
                        $initial = true;
                    } else {
                        $titles = true;
                    }
                    $suggestion = trim($suggestion, " \t\n\r\0\x0B,;");
                }
            }
        } while ($before !== $suggestion);

        return ['titles' => $titles, 'initial' => $initial, 'suggestion' => $suggestion];
    }

    public static function validate(array $data): void
    {
        Validator::make($data, ['name' => 'required|string|max:150', 'name_initial_confirmed' => 'sometimes|boolean'])->validate();
        $result = self::inspect($data['name']);
        if ($result['titles']) {
            throw ValidationException::withMessages(['name' => self::policy()['title_message']]);
        }
        if ($result['initial'] && ! ($data['name_initial_confirmed'] ?? false)) {
            throw ValidationException::withMessages(['name_initial_confirmed' => self::policy()['initial_message']]);
        }
    }
}
