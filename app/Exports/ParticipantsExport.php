<?php

namespace App\Exports;

use App\Services\Registration;
use Carbon\CarbonImmutable;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;

class ParticipantsExport
{
    public static function columns(): array
    {
        $fields = [
            ['nik', 'NIK', 16.67, 'Identitas'],
            ['name', 'Nama Lengkap Peserta', 21.44, 'Identitas'],
            ['birth_date', 'Tanggal Lahir', 12.44, 'Identitas'],
            ['whatsapp', 'Nomor Whatsapp', 15.56, 'Kontak & Alamat'],
            ['emergency_contact', 'Kontak Darurat', 13.78, 'Kontak & Alamat'],
            ['province', 'Provinsi', 9.78, 'Kontak & Alamat'],
            ['regency', 'Kota/Kabupaten', 14.56, 'Kontak & Alamat'],
            ['district', 'Kecamatan', 14.56, 'Kontak & Alamat'],
            ['village', 'Kelurahan/Desa', 14.67, 'Kontak & Alamat'],
            ['address', 'Detail Alamat', 13.89, 'Kontak & Alamat'],
            ['bib', 'Nomor BIB', 10.22, 'Pendaftaran'],
            ['lane', 'Jalur', 9.11, 'Pendaftaran'],
            ['batch', 'Batch', 14.56, 'Pendaftaran'],
            ['activity', 'Kategori', 18.44, 'Pendaftaran'],
            ['institution_name', 'Instansi', 18.33, 'Pendaftaran'],
            ['gender', 'Jenis Kelamin', 12.89, 'Identitas'],
            ['jersey_size', 'Ukuran Jersey', 13.11, 'Pendaftaran'],
            ['role', 'Peran Peserta', 12.78, 'Hubungan Peserta'],
            ['partner_name', 'Nama Pasangan Peserta/Pendamping', 32.67, 'Hubungan Peserta'],
            ['partner_bib', 'BIB Pasangan', 12.89, 'Hubungan Peserta'],
            ['validation_status', 'Status Validasi', 13.44, 'Validasi & Tiket'],
            ['rejection_reason', 'Alasan Penolakan', 16.11, 'Validasi & Tiket'],
            ['ticket_status', 'Status Tiket', 10.89, 'Validasi & Tiket'],
            ['pickup_status', 'Status Race Pack', 15.67, 'Race Pack'],
            ['pickup_method', 'Metode Pengambilan', 18.67, 'Race Pack'],
            ['pickup_representative_name', 'Nama Wakil', 23.67, 'Race Pack'],
            ['pickup_representative_whatsapp', 'Nomor WA Wakil', 19.11, 'Race Pack'],
            ['pickup_note', 'Catatan Petugas', 14.78, 'Race Pack'],
            ['blood_type', 'Golongan Darah', 15, 'Identitas'],
        ];

        return array_map(fn ($field) => array_combine(['key', 'label', 'width', 'group'], $field), $fields);
    }

    public function make(iterable $participants): Spreadsheet
    {
        $book = new Spreadsheet;
        $book->getProperties()->setCreator('HAKORDIA BEDAS RUN 2026')->setTitle('Data Peserta HAKORDIA BEDAS RUN 2026');
        $book->getDefaultStyle()->getFont()->setName('Aptos Narrow')->setSize(12)->getColor()->setRGB('000000');
        $sheet = $book->getActiveSheet()->setTitle('Sheet1');
        $sheet->getDefaultRowDimension()->setRowHeight(15);
        $sheet->getDefaultColumnDimension()->setWidth(11.22);
        $sheet->getColumnDimension('A')->setWidth(6.22);
        $sheet->getColumnDimension('AE')->setWidth(10.56);
        foreach ([1 => 'HAKORDIA BEDAS RUN 2026', 2 => 'DATA PESERTA · LENGKAP', 3 => ''] as $row => $text) {
            $sheet->mergeCells("A{$row}:D{$row}")->setCellValueExplicit("A{$row}", $text, DataType::TYPE_STRING);
            $sheet->getRowDimension($row)->setRowHeight(15.75);
        }
        $sheet->getStyle('A2:A3')->getFont()->setName('Arial');
        $sheet->setCellValue('A5', 'No');
        foreach (self::columns() as $index => $column) {
            $letter = Coordinate::stringFromColumnIndex($index + 2);
            $sheet->getColumnDimension($letter)->setWidth($column['width']);
            $sheet->setCellValueExplicit($letter.'5', $column['label'], DataType::TYPE_STRING);
        }
        $border = ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '000000']];
        $sheet->getStyle('A5:AD5')->applyFromArray([
            'font' => ['name' => 'Aptos Narrow', 'size' => 11, 'bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '274E13']],
            'borders' => ['allBorders' => $border],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);
        foreach (['B', 'T', 'U', 'Z', 'AA', 'AB', 'AC'] as $letter) {
            $sheet->getStyle($letter.'5')->getFont()->setName('Arial');
        }
        $sheet->getRowDimension(5)->setRowHeight(15.75);
        $row = 6;
        foreach ($participants as $participant) {
            $sheet->setCellValue('A'.$row, $row - 5);
            foreach (self::columns() as $index => $column) {
                $key = $column['key'];
                $cell = Coordinate::stringFromColumnIndex($index + 2).$row;
                $value = $participant[$key] ?? null;
                if ($key === 'birth_date' && $value) {
                    $sheet->setCellValue($cell, Date::PHPToExcel(CarbonImmutable::parse($value)));
                } else {
                    $sheet->setCellValueExplicit($cell, $value === null || $value === '' ? '-' : (string) $value, DataType::TYPE_STRING);
                }
            }
            $sheet->getRowDimension($row)->setRowHeight(15.75);
            $row++;
        }
        $last = $row - 1;
        if ($last >= 6) {
            $sheet->getStyle('A6:AD'.$last)->applyFromArray([
                'font' => ['name' => 'Arial', 'size' => 11, 'color' => ['rgb' => '000000']],
                'borders' => ['allBorders' => $border],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT],
            ]);
            foreach (['A', 'R', 'U', 'V'] as $letter) {
                $sheet->getStyle($letter.'6:'.$letter.$last)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            }
            $sheet->getStyle('B6:AD'.$last)->getNumberFormat()->setFormatCode('@');
            $sheet->getStyle('D6:D'.$last)->getNumberFormat()->setFormatCode('dd/mm/yyyy');
        }
        $sheet->setCellValueExplicit('A3', 'Diekspor: '.Registration::time()->setTimezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB · Jumlah peserta: '.($row - 6), DataType::TYPE_STRING);
        $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
        $sheet->getPageMargins()->setTop(.75)->setBottom(.75)->setLeft(.7)->setRight(.7)->setHeader(0)->setFooter(0);

        return $book;
    }
}
