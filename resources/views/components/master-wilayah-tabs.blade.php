@php
    $tabs = [
        'admin.master-wilayah.index' => 'Impor Wilayah',
        'admin.countries.index' => 'Negara',
        'admin.provinces.index' => 'Provinsi',
        'admin.cities.index' => 'Kabupaten/Kota',
    ];
@endphp

<nav class="bg-white shadow-sm rounded-lg" style="display: flex; flex-wrap: wrap; gap: 0.25rem; padding: 0 0.5rem;">
    @foreach ($tabs as $route => $label)
        @php
            $active = request()->routeIs($route);
        @endphp
        <a href="{{ route($route) }}"
           class="text-sm {{ $active ? 'text-blue-700' : 'text-gray-600 hover:text-gray-900' }}"
           style="padding: 0.75rem 0.75rem; border-bottom: 2px solid {{ $active ? '#2563eb' : 'transparent' }}; {{ $active ? 'font-weight: 600;' : '' }}">
            {{ $label }}
        </a>
    @endforeach
</nav>
