<?php

namespace App\Http\Controllers\Admin;

use App\Exports\MasterWilayahTemplateExport;
use App\Http\Controllers\Controller;
use App\Imports\CitiesImport;
use App\Imports\CountriesImport;
use App\Imports\ProvincesImport;
use App\Models\City;
use App\Models\Country;
use App\Models\Province;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Negara, provinsi and kabupaten/kota come from one file: the official
 * master_wilayah.xlsx, with a sheet for each. Every importer reads the whole
 * workbook and keeps only the rows shaped like its own sheet (by column
 * count), so the three run over the same file in dependency order: a
 * province needs its country, a city its province.
 */
class MasterWilayahController extends Controller
{
    public function index(): View
    {
        $this->authorize('viewAny', Country::class);
        $this->authorize('viewAny', Province::class);
        $this->authorize('viewAny', City::class);

        return view('admin.master-wilayah.index', [
            'countryCount' => Country::count(),
            'provinceCount' => Province::count(),
            'cityCount' => City::count(),
        ]);
    }

    public function template(): BinaryFileResponse
    {
        $this->authorizeImport();

        return Excel::download(new MasterWilayahTemplateExport, 'template-master-wilayah.xlsx');
    }

    public function import(Request $request): RedirectResponse
    {
        $this->authorizeImport();

        $request->validate(['file' => ['required', 'file', 'mimes:xlsx,xls']]);

        $countries = new CountriesImport;
        $provinces = new ProvincesImport;
        $cities = new CitiesImport;

        foreach ([$countries, $provinces, $cities] as $import) {
            Excel::import($import, $request->file('file'));
        }

        $status = "Negara: {$countries->created} baru, {$countries->updated} diperbarui. "
            ."Provinsi: {$provinces->created} baru, {$provinces->updated} diperbarui. "
            ."Kabupaten/kota: {$cities->created} baru, {$cities->updated} diperbarui"
            .($cities->skipped ? ", {$cities->skipped} dilewati (provinsi tidak ditemukan)." : '.');

        return back()->with('status', $status);
    }

    private function authorizeImport(): void
    {
        $this->authorize('create', Country::class);
        $this->authorize('create', Province::class);
        $this->authorize('create', City::class);
    }
}
