<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('Wilayah') }}</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-4xl mx-auto sm:px-6 lg:px-8 space-y-6">
            @if (session('status'))
                <div class="bg-green-50 text-green-700 text-sm rounded-md p-4">{{ session('status') }}</div>
            @endif

            <x-master-wilayah-tabs />

            <x-master-wilayah-import />

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(12rem, 1fr)); gap: 1rem;">
                @foreach ([
                    ['admin.countries.index', 'Negara', $countryCount],
                    ['admin.provinces.index', 'Provinsi', $provinceCount],
                    ['admin.cities.index', 'Kabupaten/Kota', $cityCount],
                ] as [$route, $label, $count])
                    <a href="{{ route($route) }}" class="bg-white shadow-sm rounded-lg p-4 hover:bg-gray-50" style="display: block;">
                        <p class="text-sm text-gray-500">{{ $label }}</p>
                        <p class="text-2xl font-semibold text-gray-800">{{ number_format($count, 0, ',', '.') }}</p>
                        <p class="text-xs text-blue-600" style="margin-top: 0.25rem;">Lihat &amp; kelola daftar &rarr;</p>
                    </a>
                @endforeach
            </div>
        </div>
    </div>
</x-app-layout>
