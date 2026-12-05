<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

class CountryTemplateExport implements FromArray, WithHeadings, WithTitle
{
    public function title(): string
    {
        return 'Daftar Negara';
    }

    public function headings(): array
    {
        return ['Kode Wilayah Negara', 'Negara'];
    }

    public function array(): array
    {
        return [
            ['ID', 'Indonesia'],
        ];
    }
}
