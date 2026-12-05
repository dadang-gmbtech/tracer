{{--
    One question's statistics, laid out like the national system's
    "Statistik Tracer Study" page: chart, then Label / (Nilai|Kode) / Jumlah / %.
    Params: title, kode, total, rows (label, jumlah, persen, optional nilai/kode),
    filter?, chart ('bar'|'pie'), note?, footer?, showTotalRow (default true).
--}}
@php
    $colors = ['#6366f1', '#22c55e', '#f59e0b', '#a855f7', '#ef4444', '#14b8a6', '#f97316'];
    $fmt = fn ($value) => number_format((float) $value, 0, ',', '.');
    $fmtPct = fn ($value) => number_format((float) $value, 2, ',', '.').'%';
    $chart = $chart ?? 'bar';
    $showTotalRow = $showTotalRow ?? true;
    $hasNilai = isset($rows[0]['nilai']);
    $hasKode = isset($rows[0]['kode']);
    $max = max(1, collect($rows)->max('jumlah'));
    $pieSlices = [];

    if ($chart === 'pie') {
        $pieSlices = \App\Support\PieChartSvg::slices(
            collect($rows)->mapWithKeys(fn ($r) => [$r['label'] => $r['jumlah']])->all(),
            collect($rows)->values()->mapWithKeys(fn ($r, $i) => [$r['label'] => $colors[$i % count($colors)]])->all(),
        );
    }
@endphp

<div style="page-break-inside: avoid; border: 1px solid #e5e7eb; padding: 8px 10px; margin-top: 10px;">
    <table style="margin: 0;">
        <tr>
            <td style="border: none; padding: 0;">
                <strong>{{ $title }}</strong><br>
                <span class="muted" style="font-size: 9px;">{{ $kode }}</span>
            </td>
            <td style="border: none; padding: 0; text-align: right; white-space: nowrap;">
                <span class="muted" style="font-size: 9px;">Total Responden</span><br>
                <strong>{{ $fmt($total) }}</strong>
            </td>
        </tr>
    </table>

    @if (! empty($filter))
        <div style="background: #f3f4f6; padding: 2px 6px; margin-top: 4px; font-size: 9px; color: #555;">Filter: {{ $filter }}</div>
    @endif

    @if (! empty($note))
        <div style="background: #eef2ff; border-left: 3px solid #6366f1; padding: 3px 6px; margin-top: 4px; font-size: 9px;">{{ $note }}</div>
    @endif

    @if ($chart === 'pie')
        <table class="chart-row" style="margin-top: 6px;">
            <tr>
                <td width="30%">
                    <img src="{{ \App\Support\PieChartSvg::dataUri($pieSlices) }}" width="110" height="110" alt="">
                </td>
                <td width="70%">
                    <div class="legend">
                        @foreach ($pieSlices as $slice)
                            <div style="font-size: 10px; margin-bottom: 2px;"><span class="legend-swatch" style="background: {{ $slice['color'] }};"></span>{{ $slice['label'] }}: {{ $fmtPct(collect($rows)->firstWhere('label', $slice['label'])['persen']) }}</div>
                        @endforeach
                    </div>
                </td>
            </tr>
        </table>
    @else
        <div class="bar-chart" style="margin-top: 6px;">
            @foreach ($rows as $i => $row)
                <div class="bar-row">
                    <div class="bar-label">{{ $row['label'] }}: {{ $fmt($row['jumlah']) }}</div>
                    <div class="bar-track"><div class="bar-fill" style="width: {{ $row['jumlah'] > 0 ? max(1, round($row['jumlah'] / $max * 100)) : 0 }}%; background: {{ $colors[$i % count($colors)] }};"></div></div>
                </div>
            @endforeach
        </div>
    @endif

    @if (! empty($footer))
        <div style="text-align: center; margin-top: 4px;">{{ $footer }}</div>
    @endif

    <table style="margin-top: 6px;">
        <thead>
            <tr>
                <th>Label</th>
                @if ($hasNilai)
                    <th>Value/Nilai</th>
                @endif
                @if ($hasKode)
                    <th>Kode</th>
                @endif
                <th style="text-align: right;">Jumlah</th>
                <th style="text-align: right;">Persentase</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr>
                    <td>{{ $row['label'] }}</td>
                    @if ($hasNilai)
                        <td>{{ $row['nilai'] }}</td>
                    @endif
                    @if ($hasKode)
                        <td>{{ $row['kode'] }}</td>
                    @endif
                    <td style="text-align: right;">{{ $fmt($row['jumlah']) }} responden</td>
                    <td style="text-align: right;">{{ $fmtPct($row['persen']) }}</td>
                </tr>
            @endforeach
            @if ($showTotalRow)
                <tr>
                    <th colspan="{{ 1 + ($hasNilai ? 1 : 0) + ($hasKode ? 1 : 0) }}">Total</th>
                    <th style="text-align: right;">{{ $fmt(collect($rows)->sum('jumlah')) }} responden</th>
                    <th style="text-align: right;">{{ $hasKode ? '-' : '100%' }}</th>
                </tr>
            @endif
        </tbody>
    </table>
</div>
