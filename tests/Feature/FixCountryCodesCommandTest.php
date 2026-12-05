<?php

namespace Tests\Feature;

use App\Models\Province;
use App\Models\TracerResponse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FixCountryCodesCommandTest extends TestCase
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

        $this->artisan('app:fix-country-codes')->assertSuccessful();

        $this->assertSame('ID', $numeric->fresh()->f5a0);
        $this->assertSame('ID', $blank->fresh()->f5a0);
        $this->assertNull($overseas->fresh()->f5a0);
        $this->assertNull($noProvince->fresh()->f5a0);
        $this->assertSame('MY', $valid->fresh()->f5a0);
    }

    public function test_dry_run_reports_changes_without_saving_them(): void
    {
        $jateng = Province::factory()->create(['code' => '33', 'name' => 'Jawa Tengah']);
        $response = TracerResponse::factory()->create(['f5a0' => '2993', 'work_province_id' => $jateng->id]);

        $this->artisan('app:fix-country-codes', ['--dry-run' => true])->assertSuccessful();

        $this->assertSame('2993', $response->fresh()->f5a0);
    }
}
