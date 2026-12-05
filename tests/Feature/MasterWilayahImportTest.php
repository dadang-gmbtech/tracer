<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Country;
use App\Models\Province;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * Covers MasterWilayahController::import(): one master_wilayah.xlsx, with
 * its three sheets (Daftar Negara / Daftar Provinsi / Daftar Kota atau
 * Kabupaten), fills countries, provinces and cities in a single upload.
 */
class MasterWilayahImportTest extends TestCase
{
    use RefreshDatabase;

    private const CITY_HEADERS = ['Kode Wilayah Negara', 'Negara', 'Kode Wilayah Provinsi', 'Provinsi', 'Kode Wilayah Kota/Kabupaten', 'Kota/Kabupaten'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    /**
     * A workbook shaped like master_wilayah.xlsx. Cells are written as text,
     * as in the official file, so codes keep their leading zero.
     *
     * @param  list<list<string>>  $countries
     * @param  list<list<string>>  $provinces
     * @param  list<list<string>>  $cities
     */
    private function masterWilayahFile(array $countries = [], array $provinces = [], array $cities = []): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->removeSheetByIndex(0);

        foreach ([
            'Daftar Negara' => [['Kode Wilayah Negara', 'Negara'], ...$countries],
            'Daftar Provinsi' => [['Kode Wilayah Negara', 'Negara', 'Kode Wilayah Provinsi', 'Provinsi'], ...$provinces],
            'Daftar Kota atau Kabupaten' => [self::CITY_HEADERS, ...$cities],
        ] as $title => $rows) {
            $sheet = $spreadsheet->createSheet();
            $sheet->setTitle($title);

            foreach ($rows as $r => $row) {
                foreach ($row as $c => $value) {
                    $sheet->setCellValueExplicit([$c + 1, $r + 1], $value, 's');
                }
            }
        }

        $path = tempnam(sys_get_temp_dir(), 'wilayah').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        return new UploadedFile($path, 'master_wilayah.xlsx', null, null, true);
    }

    public function test_one_master_wilayah_file_imports_countries_provinces_and_cities(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin Universitas');

        $file = $this->masterWilayahFile(
            [['ID', 'Indonesia'], ['AE', 'United Arab Emirates']],
            [['ID', 'Indonesia', '010000', 'Prov. D.K.I. Jakarta'], ['ID', 'Indonesia', '020000', 'Prov. Jawa Barat']],
            [
                ['ID', 'Prov. D.K.I. Jakarta', '010000', 'Prov. D.K.I. Jakarta', '010100', 'Kab. Kepulauan Seribu'],
                ['ID', 'Prov. Jawa Barat', '020000', 'Prov. Jawa Barat', '020500', 'Kab. Bogor'],
            ],
        );

        $response = $this->actingAs($admin)
            ->from(route('admin.provinces.index'))
            ->post(route('admin.master-wilayah.import'), ['file' => $file]);

        $response->assertRedirect(route('admin.provinces.index'));
        $response->assertSessionHas('status', fn (string $status) => str_contains($status, 'Kabupaten/kota: 2 baru'));

        $indonesia = Country::where('code', 'ID')->firstOrFail();
        $this->assertDatabaseHas('countries', ['code' => 'AE', 'name' => 'United Arab Emirates']);
        $this->assertDatabaseHas('provinces', ['code' => '010000', 'name' => 'D.K.I. Jakarta', 'country_id' => $indonesia->id]);

        $jabar = Province::where('code', '020000')->firstOrFail();
        $this->assertSame('Jawa Barat', $jabar->name);
        $this->assertDatabaseHas('cities', ['province_id' => $jabar->id, 'code' => '020500', 'name' => 'Kab. Bogor']);
        $this->assertSame(2, City::count());
        // No sheet's rows leak into another's table.
        $this->assertDatabaseMissing('provinces', ['name' => 'Indonesia']);
    }

    public function test_the_luar_negeri_city_is_placed_under_the_luar_negeri_province(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin Universitas');

        // As in the official file: neither row carries a country or a province.
        $file = $this->masterWilayahFile(
            [['ID', 'Indonesia']],
            [['', '', '999999', 'Luar Negeri']],
            [['', '', '', '', '999999', 'Luar Negeri']],
        );

        $this->actingAs($admin)->post(route('admin.master-wilayah.import'), ['file' => $file]);

        $luarNegeri = Province::where('code', '999999')->firstOrFail();
        $this->assertDatabaseHas('cities', ['province_id' => $luarNegeri->id, 'code' => '999999', 'name' => 'Luar Negeri']);
    }

    public function test_reimporting_updates_existing_rows_instead_of_duplicating_them(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin Universitas');

        // Pre-existing row under the old BPS-style code, matching by name only.
        $existing = Province::factory()->create(['code' => '33', 'name' => 'Jawa Tengah']);

        $file = $this->masterWilayahFile(
            [['ID', 'Indonesia']],
            [['ID', 'Indonesia', '030000', 'Prov. Jawa Tengah']],
        );

        $this->actingAs($admin)->post(route('admin.master-wilayah.import'), ['file' => $file]);

        $this->assertSame(1, Province::where('name', 'Jawa Tengah')->count());
        $this->assertDatabaseHas('provinces', ['id' => $existing->id, 'code' => '030000']);
    }

    public function test_a_code_already_held_by_another_row_updates_that_row_instead_of_failing(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin Universitas');

        $jabar = Province::factory()->create(['code' => '020000', 'name' => 'Jawa Barat']);
        // Already holds the code, under a different name...
        $byCode = City::factory()->create(['province_id' => $jabar->id, 'code' => '020500', 'name' => 'Kabupaten Bogor']);
        // ...while another row has the file's name but no code yet.
        City::factory()->create(['province_id' => $jabar->id, 'code' => null, 'name' => 'Kab. Bogor']);
        // A province name taken by one row, its code by another.
        Province::factory()->create(['code' => '33', 'name' => 'Jawa Tengah']);
        $jatengByCode = Province::factory()->create(['code' => '030000', 'name' => 'Prov Jateng']);

        $file = $this->masterWilayahFile(
            [['ID', 'Indonesia']],
            [['ID', 'Indonesia', '020000', 'Prov. Jawa Barat'], ['ID', 'Indonesia', '030000', 'Prov. Jawa Tengah']],
            [['ID', 'Prov. Jawa Barat', '020000', 'Prov. Jawa Barat', '020500', 'Kab. Bogor']],
        );

        $this->actingAs($admin)->post(route('admin.master-wilayah.import'), ['file' => $file])->assertRedirect();

        $this->assertDatabaseHas('cities', ['id' => $byCode->id, 'code' => '020500', 'name' => 'Kab. Bogor']);
        $this->assertDatabaseHas('provinces', ['id' => $jatengByCode->id, 'code' => '030000', 'name' => 'Jawa Tengah']);
    }

    public function test_the_template_has_the_three_master_wilayah_sheets(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin Universitas');

        $response = $this->actingAs($admin)->get(route('admin.master-wilayah.template'));

        $response->assertOk();
        $this->assertSame(
            ['Daftar Negara', 'Daftar Provinsi', 'Daftar Kota atau Kabupaten'],
            IOFactory::load($response->getFile()->getPathname())->getSheetNames(),
        );
    }

    public function test_the_wilayah_page_holds_the_only_import_and_the_menu_has_one_wilayah_entry(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin Universitas');

        $this->actingAs($admin)->get(route('admin.master-wilayah.index'))
            ->assertOk()
            ->assertSee(route('admin.master-wilayah.import'))
            ->assertSee(route('admin.master-wilayah.index'))
            ->assertDontSee('>Negara</a>', false);

        foreach (['admin.countries.index', 'admin.provinces.index', 'admin.cities.index'] as $route) {
            $this->actingAs($admin)->get(route($route))
                ->assertOk()
                ->assertSee(route('admin.master-wilayah.index'))
                ->assertDontSee(route('admin.master-wilayah.import'));
        }
    }

    public function test_admin_universitas_can_create_edit_and_delete_a_country(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin Universitas');

        $this->actingAs($admin)->post(route('admin.countries.store'), ['code' => 'SG', 'name' => 'Singapore'])
            ->assertRedirect(route('admin.countries.index'));
        $country = Country::where('code', 'SG')->firstOrFail();

        $this->actingAs($admin)->put(route('admin.countries.update', $country), ['code' => 'SG', 'name' => 'Singapura'])
            ->assertRedirect(route('admin.countries.index'));
        $this->assertDatabaseHas('countries', ['id' => $country->id, 'name' => 'Singapura']);

        $this->actingAs($admin)->delete(route('admin.countries.destroy', $country))
            ->assertRedirect(route('admin.countries.index'));
        $this->assertDatabaseMissing('countries', ['id' => $country->id]);
    }

    public function test_only_super_admin_and_admin_universitas_can_import_master_wilayah_data(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin Fakultas');

        $file = $this->masterWilayahFile([['ID', 'Indonesia']]);

        $this->actingAs($admin)->post(route('admin.master-wilayah.import'), ['file' => $file])->assertForbidden();
        $this->assertDatabaseMissing('countries', ['code' => 'ID']);
    }
}
