{{--
    "Statistik Tracer Study" as the national tracer system shows it, from
    TracerStatisticsService. Appended after the report's own sections.
--}}
@php
    $fmt = fn ($value) => number_format((float) $value, 0, ',', '.');
    $fmtPct = fn ($value) => number_format((float) $value, 2, ',', '.').'%';
    $skala = \App\Services\TracerStatisticsService::SKALA;
@endphp

<h2 style="page-break-before: always;">Statistik Tracer Study</h2>
<p class="narrative">
    Statistik per pertanyaan dengan susunan, filter, dan pengelompokan jawaban yang sama seperti halaman
    "Statistik Tracer Study" pada sistem Tracer Study nasional, dari {{ $fmt($stats['total_responden']) }} responden
    tahun lulus ini pada cakupan laporan.
</p>

@include('reports.partials.statistic-card', [
    'title' => 'Take home pay — rentang & rata-rata (F505)',
    'kode' => 'F505',
    'total' => $stats['f505']['total'],
    'rows' => $stats['f505']['rows'],
    'footer' => 'Rata-rata: '.number_format($stats['f505']['rata_rata'], 2, ',', '.'),
    'note' => 'Mengikuti cara hitung sistem nasional: isian 0 (tidak diisi pada data impor) ikut dihitung dan masuk rentang s.d. Rp1.500.000, sehingga angkanya berbeda dengan bagian pendapatan di atas yang hanya menghitung alumni yang mengisi.',
])

@include('reports.partials.statistic-card', [
    'title' => '[F1201] Sebutkan sumber dana dalam pembiayaan kuliah? (bukan ketika Studi Lanjut)',
    'kode' => 'F1201',
    'total' => $stats['f1201']['total'],
    'rows' => $stats['f1201']['rows'],
])

@include('reports.partials.statistic-card', [
    'title' => '[F8] Jelaskan status Anda saat ini?',
    'kode' => 'F8',
    'total' => $stats['f8']['total'],
    'rows' => $stats['f8']['rows'],
    'chart' => 'pie',
])

@include('reports.partials.statistic-card', [
    'title' => '[F1101] Apa jenis perusahaan/instansi/institusi tempat anda bekerja sekarang?',
    'kode' => 'F1101',
    'total' => $stats['f1101']['total'],
    'rows' => $stats['f1101']['rows'],
    'filter' => 'F8 = 1',
])

@include('reports.partials.statistic-card', [
    'title' => 'Mendapatkan pekerjaan — rentang bulan (F502)',
    'kode' => 'F502',
    'total' => $stats['f502_bekerja']['total'],
    'rows' => $stats['f502_bekerja']['rows'],
    'filter' => 'F8 = 1',
    'note' => 'Rentang saling beririsan (0–6 bulan juga termasuk 0–12 bulan); persentase dihitung dari seluruh responden dengan filter ini.',
    'showTotalRow' => false,
])

@include('reports.partials.statistic-card', [
    'title' => '[F502] Dalam berapa bulan setelah lulus anda memulai wiraswasta? — rentang bulan',
    'kode' => 'F502',
    'total' => $stats['f502_wiraswasta']['total'],
    'rows' => $stats['f502_wiraswasta']['rows'],
    'filter' => 'F8 = 3',
    'showTotalRow' => false,
])

@foreach (['f17a' => 'Kompetensi Dikuasai Saat Lulus (F17A)', 'f17b' => 'Kompetensi Diperlukan Dalam Pekerjaan (F17B)'] as $key => $title)
    @if (! empty($stats[$key]))
        <div style="page-break-inside: avoid; border: 1px solid #e5e7eb; padding: 8px 10px; margin-top: 10px;">
            <strong>{{ $title }}</strong><br>
            <span class="muted" style="font-size: 9px;">{{ strtoupper($key) }} — jumlah responden (persentase) per tingkat, skala 1 (Sangat Rendah) sampai 5 (Sangat Tinggi)</span>
            <table style="margin-top: 6px; font-size: 9px;">
                <thead>
                    <tr>
                        <th>Kompetensi</th>
                        @foreach ($skala as $nilai => $label)
                            <th style="text-align: right;">{{ $nilai }}. {{ $label }}</th>
                        @endforeach
                        <th style="text-align: right;">Total</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($stats[$key] as $item)
                        <tr>
                            <td>{{ $item['label'] }}<br><span class="muted">{{ $item['kode'] }}</span></td>
                            @foreach ($skala as $nilai => $label)
                                <td style="text-align: right;">
                                    {{ $fmt($item['distribusi'][$nilai]) }}<br>
                                    <span class="muted">{{ $fmtPct($item['total'] ? $item['distribusi'][$nilai] / $item['total'] * 100 : 0) }}</span>
                                </td>
                            @endforeach
                            <td style="text-align: right;">{{ $fmt($item['total']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endforeach

@include('reports.partials.statistic-card', [
    'title' => '[F4] Bagaimana anda mencari pekerjaan tersebut?',
    'kode' => 'F4',
    'total' => $stats['f4']['total'],
    'rows' => $stats['f4']['rows'],
    'filter' => 'F8 = 1, 5',
    'note' => 'Multiple-answer: satu responden dapat memilih lebih dari satu opsi, sehingga total persentase antar opsi dapat melebihi 100%.',
])

@include('reports.partials.statistic-card', [
    'title' => 'Keselarasan Horizontal',
    'kode' => 'F14',
    'total' => $stats['f14']['total'],
    'rows' => $stats['f14']['rows'],
    'filter' => 'F8 = 1',
    'chart' => 'pie',
    'note' => 'Selaras: jawaban F14 bernilai 1–3 (sangat relevan sampai cukup relevan). Tidak Selaras: 4–5 (kurang relevan atau tidak relevan).',
])

@include('reports.partials.statistic-card', [
    'title' => 'Keselarasan Vertikal',
    'kode' => 'F15',
    'total' => $stats['f15']['total'],
    'rows' => $stats['f15']['rows'],
    'filter' => 'F8 = 1',
    'chart' => 'pie',
    'note' => 'Tinggi: setingkat lebih tinggi (1). Sama: tingkat yang sama (2). Rendah: setingkat lebih rendah atau tidak perlu pendidikan tinggi (3–4).',
])
