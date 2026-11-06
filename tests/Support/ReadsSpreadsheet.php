<?php

namespace Tests\Support;

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

trait ReadsSpreadsheet
{
    protected function readSpreadsheet(string $bytes): Spreadsheet
    {
        $file = tempnam(sys_get_temp_dir(), 'hakordia-xlsx-');
        try {
            file_put_contents($file, $bytes);

            return IOFactory::load($file);
        } finally {
            unlink($file);
        }
    }
}
