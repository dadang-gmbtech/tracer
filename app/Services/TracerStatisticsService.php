<?php

namespace App\Services;

use App\Models\Alumni;
use App\Models\TracerResponse;
use Illuminate\Support\Collection;

/**
 * The per-question statistics the national tracer system shows on its
 * "Statistik Tracer Study" page, computed the same way from this system's
 * data so the auto report can carry them next to its own analysis: same
 * questions, filters (e.g. F1101 only for F8 = 1), answer groupings (F14
 * Selaras/Tidak Selaras, F15 Tinggi/Sama/Rendah) and salary/waiting-time
 * ranges. Where the national page counts differently from the rest of the
 * report (F505 includes the 0 that imported files hold for "not filled"),
 * this follows the national page, since matching its numbers is the point.
 */
class TracerStatisticsService
{
    private const F8_LABELS = [
        1 => 'Bekerja (full time / part time)', 2 => 'Belum memungkinkan bekerja', 3 => 'Wiraswasta',
        4 => 'Melanjutkan Pendidikan', 5 => 'Tidak kerja tetapi sedang mencari kerja',
    ];

    private const F1201_LABELS = [
        1 => 'Biaya Sendiri/Keluarga', 2 => 'Beasiswa ADIK', 3 => 'Beasiswa BIDIKMISI/KIP-K', 4 => 'Beasiswa PPA',
        5 => 'Beasiswa AFIRMASI', 6 => 'Beasiswa Perusahaan/Swasta', 7 => 'Lainnya', 8 => 'Beasiswa Pemerintah Daerah',
    ];

    /** In the national page's order. */
    private const F1101_LABELS = [
        1 => 'Instansi pemerintah', 6 => 'BUMN/BUMD', 7 => 'Institusi/Organisasi Multilateral',
        2 => 'Organisasi non-profit/Lembaga Swadaya Masyarakat', 3 => 'Perusahaan swasta',
        4 => 'Wiraswasta/perusahaan sendiri', 5 => 'Lainnya',
    ];

    private const F4_LABELS = [
        401 => 'Melalui iklan di koran/majalah, brosur', 402 => 'Melamar ke perusahaan tanpa mengetahui lowongan yang ada',
        403 => 'Pergi ke bursa/pameran kerja', 404 => 'Mencari lewat internet/iklan online/milis',
        405 => 'Dihubungi oleh perusahaan', 406 => 'Menghubungi Kemenakertrans',
        407 => 'Menghubungi agen tenaga kerja komersial/swasta',
        408 => 'Memperoleh informasi dari pusat/kantor pengembangan karir fakultas/universitas',
        409 => 'Menghubungi kantor kemahasiswaan/hubungan alumni', 410 => 'Membangun jejaring (network) sejak masih kuliah',
        411 => 'Melalui relasi (misalnya dosen, orang tua, saudara, teman, dll.)', 412 => 'Membangun bisnis sendiri',
        413 => 'Melalui penempatan kerja atau magang', 414 => 'Bekerja di tempat yang sama dengan tempat kerja semasa kuliah',
        415 => 'Lainnya',
    ];

    /** Competency => [F17A code (saat lulus), F17B code (diperlukan dalam pekerjaan)]. */
    private const KOMPETENSI = [
        'Etika' => [1761, 1762], 'Keahlian berdasarkan bidang ilmu' => [1763, 1764], 'Bahasa Inggris' => [1765, 1766],
        'Penggunaan Teknologi Informasi' => [1767, 1768], 'Komunikasi' => [1769, 1770], 'Kerja sama tim' => [1771, 1772],
        'Pengembangan' => [1773, 1774], 'Berpikir kritis' => [1775, 1776], 'Kreativitas' => [1777, 1778],
        'Kewirausahaan' => [1779, 1780], 'Adaptasi' => [1781, 1782],
    ];

    public const SKALA = [1 => 'Sangat Rendah', 2 => 'Rendah', 3 => 'Netral', 4 => 'Tinggi', 5 => 'Sangat Tinggi'];

    /**
     * @param  Collection<int, Alumni>  $alumni  the cohort the report covers (one graduation year, already scoped)
     * @return array<string, mixed>
     */
    public function forAlumni(Collection $alumni): array
    {
        $responses = $alumni
            ->map(fn (Alumni $a) => $a->tracerResponse)
            ->filter()
            ->values();

        $byStatus = fn (int ...$statuses) => $responses->filter(fn (TracerResponse $r) => in_array((int) $r->f8, $statuses, true));

        return [
            'total_responden' => $responses->count(),
            'f505' => $this->takeHomePay($responses),
            'f1201' => $this->options($responses, 'f1201', self::F1201_LABELS),
            'f8' => $this->options($responses, 'f8', self::F8_LABELS),
            'f1101' => $this->options($byStatus(TracerResponse::STATUS_BEKERJA), 'f1101', self::F1101_LABELS),
            'f502_bekerja' => $this->waitingTime($byStatus(TracerResponse::STATUS_BEKERJA)),
            'f502_wiraswasta' => $this->waitingTime($byStatus(TracerResponse::STATUS_WIRASWASTA)),
            'f17a' => $this->competencies($responses, 0),
            'f17b' => $this->competencies($responses, 1),
            'f4' => $this->jobSearch($byStatus(TracerResponse::STATUS_BEKERJA, TracerResponse::STATUS_MENCARI_KERJA)),
            'f14' => $this->grouped($byStatus(TracerResponse::STATUS_BEKERJA), 'f14', [
                'Selaras' => [1, 2, 3], 'Tidak Selaras' => [4, 5],
            ]),
            'f15' => $this->grouped($byStatus(TracerResponse::STATUS_BEKERJA), 'f15', [
                'Tinggi' => [1], 'Sama' => [2], 'Rendah' => [3, 4],
            ]),
        ];
    }

    /**
     * @param  Collection<int, TracerResponse>  $responses
     * @param  array<int, string>  $labels
     * @return array{total: int, rows: list<array{label: string, nilai: int, jumlah: int, persen: float}>}
     */
    private function options(Collection $responses, string $field, array $labels): array
    {
        $values = $responses->pluck($field)->filter(fn ($v) => $v !== null)->map(fn ($v) => (int) $v)
            ->filter(fn (int $v) => isset($labels[$v]));
        $total = $values->count();
        $counts = $values->countBy();

        $rows = [];
        foreach ($labels as $value => $label) {
            $jumlah = $counts->get($value, 0);
            $rows[] = ['label' => $label, 'nilai' => $value, 'jumlah' => $jumlah, 'persen' => $this->percent($jumlah, $total)];
        }

        return ['total' => $total, 'rows' => $rows];
    }

    /**
     * @param  Collection<int, TracerResponse>  $responses
     * @param  array<string, list<int>>  $groups
     * @return array{total: int, rows: list<array{label: string, jumlah: int, persen: float}>}
     */
    private function grouped(Collection $responses, string $field, array $groups): array
    {
        $values = $responses->pluck($field)->filter(fn ($v) => $v !== null)->map(fn ($v) => (int) $v)
            ->filter(fn (int $v) => in_array($v, array_merge(...array_values($groups)), true));
        $total = $values->count();

        $rows = [];
        foreach ($groups as $label => $members) {
            $jumlah = $values->filter(fn (int $v) => in_array($v, $members, true))->count();
            $rows[] = ['label' => $label, 'jumlah' => $jumlah, 'persen' => $this->percent($jumlah, $total)];
        }

        return ['total' => $total, 'rows' => $rows];
    }

    /**
     * @param  Collection<int, TracerResponse>  $responses
     * @return array{total: int, rata_rata: float, rows: list<array{label: string, jumlah: int, persen: float}>}
     */
    private function takeHomePay(Collection $responses): array
    {
        $values = $responses->pluck('f505')->filter(fn ($v) => $v !== null)->map(fn ($v) => (float) $v);
        $total = $values->count();

        $ranges = [
            's.d. Rp1.500.000' => [0, 1_500_000], 'Rp1.500.000 - Rp2.500.000' => [1_500_000, 2_500_000],
            'Rp2.500.000 - Rp5.000.000' => [2_500_000, 5_000_000], 'Rp5.000.000 - Rp10.000.000' => [5_000_000, 10_000_000],
            'Rp10.000.000 - Rp20.000.000' => [10_000_000, 20_000_000], 'Di atas Rp20.000.000' => [20_000_000, INF],
        ];

        $rows = [];
        foreach ($ranges as $label => [$from, $to]) {
            // The first range includes its lower bound (0); each range includes its upper bound.
            $jumlah = $values->filter(fn (float $v) => ($from === 0 ? $v >= 0 : $v > $from) && $v <= $to)->count();
            $rows[] = ['label' => $label, 'jumlah' => $jumlah, 'persen' => $this->percent($jumlah, $total)];
        }

        return ['total' => $total, 'rata_rata' => $total ? round($values->avg(), 2) : 0.0, 'rows' => $rows];
    }

    /**
     * Overlapping ranges, as on the national page (0-6 is also inside 0-12);
     * each is a share of everyone in the status, so they don't add up to 100%.
     *
     * @param  Collection<int, TracerResponse>  $responses
     * @return array{total: int, rows: list<array{label: string, jumlah: int, persen: float}>}
     */
    private function waitingTime(Collection $responses): array
    {
        $total = $responses->count();
        $months = $responses->pluck('f502')->filter(fn ($v) => $v !== null)->map(fn ($v) => (int) $v);

        $rows = [];
        foreach ([
            '0-6 bulan' => fn (int $m) => $m <= 6,
            '0-12 bulan' => fn (int $m) => $m <= 12,
            '6-12 bulan' => fn (int $m) => $m > 6 && $m <= 12,
            'Di atas 12 bulan' => fn (int $m) => $m > 12,
        ] as $label => $inRange) {
            $jumlah = $months->filter($inRange)->count();
            $rows[] = ['label' => $label, 'jumlah' => $jumlah, 'persen' => $this->percent($jumlah, $total)];
        }

        return ['total' => $total, 'rows' => $rows];
    }

    /**
     * @param  Collection<int, TracerResponse>  $responses
     * @param  int  $which  0 = F17A (dikuasai saat lulus), 1 = F17B (diperlukan dalam pekerjaan)
     * @return list<array{label: string, kode: string, total: int, distribusi: array<int, int>}>
     */
    private function competencies(Collection $responses, int $which): array
    {
        $items = [];
        foreach (self::KOMPETENSI as $label => $codes) {
            $field = 'f'.$codes[$which];
            $values = $responses->pluck($field)->filter(fn ($v) => $v !== null)->map(fn ($v) => (int) $v)
                ->filter(fn (int $v) => $v >= 1 && $v <= 5);

            if ($values->isEmpty()) {
                continue;
            }

            $counts = $values->countBy();
            $items[] = [
                'label' => $label,
                'kode' => strtoupper($field),
                'total' => $values->count(),
                'distribusi' => array_map(fn (int $v) => $counts->get($v, 0), array_combine(array_keys(self::SKALA), array_keys(self::SKALA))),
            ];
        }

        return $items;
    }

    /**
     * F4 is multiple-answer: the base is everyone (F8 = 1 or 5) who ticked
     * at least one way, so the shares can add up past 100%.
     *
     * @param  Collection<int, TracerResponse>  $responses
     * @return array{total: int, rows: list<array{label: string, kode: string, jumlah: int, persen: float}>}
     */
    private function jobSearch(Collection $responses): array
    {
        $ticked = fn (TracerResponse $r, int $code) => (bool) $r->{"f{$code}"};
        $answered = $responses->filter(fn (TracerResponse $r) => collect(array_keys(self::F4_LABELS))->contains(fn (int $c) => $ticked($r, $c)));
        $total = $answered->count();

        $rows = [];
        foreach (self::F4_LABELS as $code => $label) {
            $jumlah = $answered->filter(fn (TracerResponse $r) => $ticked($r, $code))->count();
            $rows[] = ['label' => $label, 'kode' => "F{$code}", 'jumlah' => $jumlah, 'persen' => $this->percent($jumlah, $total)];
        }

        return ['total' => $total, 'rows' => $rows];
    }

    private function percent(int $part, int $total): float
    {
        return $total > 0 ? round($part / $total * 100, 2) : 0.0;
    }
}
