<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Province;
use App\Models\TracerResponse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FixTracerCodesCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_replaces_invalid_country_codes_with_id_for_indonesian_work_provinces(): void
    {
        $jateng = Province::factory()->create(['code' => '33', 'name' => 'Jawa Tengah']);
        $abroad = Province::factory()->create(['code' => '99', 'name' => 'Luar Negeri']);

        $numeric = TracerResponse::factory()->create(['f5a0' => '2993', 'work_province_id' => $jateng->id]);
        $blank = TracerResponse::factory()->create(['f5a0' => null, 'work_province_id' => $jateng->id]);
        $overseas = TracerResponse::factory()->create(['f5a0' => '2993', 'work_province_id' => $abroad->id]);
        $noProvince = TracerResponse::factory()->create(['f5a0' => '0', 'work_province_id' => null]);
        $valid = TracerResponse::factory()->create(['f5a0' => 'MY', 'work_province_id' => $abroad->id]);

        $this->artisan('app:fix-tracer-codes')->assertSuccessful();

        $this->assertSame('ID', $numeric->fresh()->f5a0);
        $this->assertSame('ID', $blank->fresh()->f5a0);
        $this->assertNull($overseas->fresh()->f5a0);
        $this->assertNull($noProvince->fresh()->f5a0);
        $this->assertSame('MY', $valid->fresh()->f5a0);
    }

    public function test_it_clears_f5e_values_other_than_belum_or_sudah(): void
    {
        $invalid = TracerResponse::factory()->create(['f5e' => 2993]);
        $belum = TracerResponse::factory()->create(['f5e' => 0]);
        $sudah = TracerResponse::factory()->create(['f5e' => 1]);

        $this->artisan('app:fix-tracer-codes')->assertSuccessful();

        $this->assertNull($invalid->fresh()->f5e);
        $this->assertSame(0, (int) $belum->fresh()->f5e);
        $this->assertSame(1, (int) $sudah->fresh()->f5e);
    }

    public function test_codes_excel_stored_as_numbers_get_their_leading_zero_back_and_resolve_the_work_location(): void
    {
        $jabar = Province::factory()->create(['code' => '020000', 'name' => 'Jawa Barat']);
        $bogor = City::factory()->create(['code' => '020500', 'province_id' => $jabar->id]);

        $response = TracerResponse::factory()->create([
            'f5a0' => '2993', 'f5a1' => '20000', 'f5a2' => '20500',
            'work_province_id' => null, 'work_city_id' => null,
        ]);

        $this->artisan('app:fix-tracer-codes')->assertSuccessful();

        $response->refresh();
        $this->assertSame('020000', $response->f5a1);
        $this->assertSame('020500', $response->f5a2);
        $this->assertSame($jabar->id, $response->work_province_id);
        $this->assertSame($bogor->id, $response->work_city_id);
        $this->assertSame('ID', $response->f5a0);
    }

    public function test_dry_run_reports_changes_without_saving_them(): void
    {
        $jateng = Province::factory()->create(['code' => '33', 'name' => 'Jawa Tengah']);
        $response = TracerResponse::factory()->create(['f5a0' => '2993', 'f5e' => 2993, 'work_province_id' => $jateng->id]);

        $this->artisan('app:fix-tracer-codes', ['--dry-run' => true])->assertSuccessful();

        $this->assertSame('2993', $response->fresh()->f5a0);
        $this->assertSame(2993, (int) $response->fresh()->f5e);
    }
}
