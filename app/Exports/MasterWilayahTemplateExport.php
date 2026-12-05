<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * Same three sheets as the official master_wilayah.xlsx, so that file can be
 * imported as-is through MasterWilayahController::import().
 */
class MasterWilayahTemplateExport implements Export, WithMultipleSheets
{
    public function sheets(): array
    {
        return [new CountryTemplateExport, new ProvinceTemplateExport, new CityTemplateExport];
    }
}
