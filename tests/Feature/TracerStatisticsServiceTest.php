<?php

namespace Tests\Feature;

use App\Models\Alumni;
use App\Models\TracerResponse;
use App\Models\User;
use App\Services\TracerStatisticsService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

class TracerStatisticsServiceTest extends TestCase
{
    use RefreshDatabase;

    /** @param  list<array<string, mixed>>  $answers */
    private function cohort(array $answers): Collection
    {
        foreach ($answers as $attributes) {
            TracerResponse::factory()->create(['alumni_id' => Alumni::factory()->create(['graduation_year' => 2024])->id, ...$attributes]);
        }

        Alumni::factory()->create(['graduation_year' => 2024]); // never answered

        return Alumni::with('tracerResponse')->where('graduation_year', 2024)->get();
    }

    /** @return array<string, int> label => jumlah */
    private function counts(array $statistic): array
    {
        return collect($statistic['rows'])->mapWithKeys(fn ($row) => [$row['label'] => $row['jumlah']])->all();
    }

    public function test_it_counts_each_question_with_the_national_filters_and_groupings(): void
    {
        $stats = app(TracerStatisticsService::class)->forAlumni($this->cohort([
            ['f8' => 1, 'f505' => 0, 'f1101' => 3, 'f502' => 3, 'f14' => 2, 'f15' => 2, 'f404' => true, 'f411' => true],
            ['f8' => 1, 'f505' => 6_000_000, 'f1101' => 1, 'f502' => 9, 'f14' => 5, 'f15' => 4],
            ['f8' => 3, 'f505' => 25_000_000, 'f1101' => 3, 'f502' => 14, 'f14' => 1, 'f15' => 1],
            ['f8' => 5, 'f505' => null, 'f404' => true],
        ]));

        $this->assertSame(4, $stats['total_responden']);
        $this->assertSame(4, $stats['f8']['total']);
        $this->assertSame(2, $this->counts($stats['f8'])['Bekerja (full time / part time)']);

        // F505: 0 counts (s.d. Rp1.500.000), blank doesn't.
        $this->assertSame(3, $stats['f505']['total']);
        $this->assertSame(1, $this->counts($stats['f505'])['s.d. Rp1.500.000']);
        $this->assertSame(1, $this->counts($stats['f505'])['Di atas Rp20.000.000']);
        $this->assertEqualsWithDelta(31_000_000 / 3, $stats['f505']['rata_rata'], 0.01);

        // F1101, F14, F15: only F8 = 1.
        $this->assertSame(2, $stats['f1101']['total']);
        $this->assertSame(['Selaras' => 1, 'Tidak Selaras' => 1], $this->counts($stats['f14']));
        $this->assertSame(['Tinggi' => 0, 'Sama' => 1, 'Rendah' => 1], $this->counts($stats['f15']));

        // F502: overlapping ranges, share of everyone in the status.
        $bekerja = $this->counts($stats['f502_bekerja']);
        $this->assertSame(2, $stats['f502_bekerja']['total']);
        $this->assertSame([1, 2, 1, 0], [$bekerja['0-6 bulan'], $bekerja['0-12 bulan'], $bekerja['6-12 bulan'], $bekerja['Di atas 12 bulan']]);
        $this->assertSame(1, $this->counts($stats['f502_wiraswasta'])['Di atas 12 bulan']);

        // F4: F8 = 1 or 5 who ticked at least one way.
        $this->assertSame(2, $stats['f4']['total']);
        $this->assertSame(2, $this->counts($stats['f4'])['Mencari lewat internet/iklan online/milis']);
        $this->assertEquals(50.0, collect($stats['f4']['rows'])->firstWhere('kode', 'F411')['persen']);
    }

    public function test_competencies_count_only_ratings_from_1_to_5(): void
    {
        $stats = app(TracerStatisticsService::class)->forAlumni($this->cohort([
            ['f8' => 1, 'f1761' => 4, 'f1762' => 5],
            ['f8' => 1, 'f1761' => 4, 'f1762' => 0],
        ]));

        $etikaA = collect($stats['f17a'])->firstWhere('kode', 'F1761');
        $etikaB = collect($stats['f17b'])->firstWhere('kode', 'F1762');

        $this->assertSame(2, $etikaA['total']);
        $this->assertSame(2, $etikaA['distribusi'][4]);
        $this->assertSame(1, $etikaB['total']);
        $this->assertNull(collect($stats['f17a'])->firstWhere('kode', 'F1763'));
    }

    public function test_the_report_section_renders_and_the_pdf_still_generates(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $stats = app(TracerStatisticsService::class)->forAlumni($this->cohort([
            ['f8' => 1, 'f505' => 4_500_000, 'f1101' => 3, 'f502' => 2, 'f14' => 1, 'f15' => 2, 'f1201' => 1, 'f404' => true, 'f1761' => 3, 'f1762' => 4],
            ['f8' => 4, 'f505' => 0, 'f1201' => 3],
        ]));

        $html = view('reports.partials.national-statistics', ['stats' => $stats])->render();

        foreach (['Statistik Tracer Study', 'Take home pay', '[F1201]', '[F8]', '[F1101]', 'Kompetensi Dikuasai Saat Lulus (F17A)', '[F4]', 'Keselarasan Horizontal', 'Keselarasan Vertikal'] as $heading) {
            $this->assertStringContainsString($heading, $html);
        }

        $admin = User::factory()->create();
        $admin->assignRole('Admin Universitas');

        $this->actingAs($admin)->get(route('reports.auto.download', ['year' => 2024]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }
}
