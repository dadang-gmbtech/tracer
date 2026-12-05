<div class="bg-white shadow-sm rounded-lg p-4">
    <p class="text-sm font-medium text-gray-700">Impor master wilayah via Excel</p>
    <p class="text-xs text-gray-500" style="margin-top: 0.25rem; margin-bottom: 0.75rem;">
        Satu file master_wilayah.xlsx sekaligus mengisi negara, provinsi, dan kabupaten/kota
        (sheet Daftar Negara, Daftar Provinsi, Daftar Kota atau Kabupaten).
    </p>
    <div class="flex flex-wrap items-center gap-3">
        <a href="{{ route('admin.master-wilayah.template') }}" class="text-sm text-blue-600 hover:underline">Unduh Template</a>
        <form method="POST" action="{{ route('admin.master-wilayah.import') }}" enctype="multipart/form-data" class="flex items-center gap-2">
            @csrf
            <input type="file" name="file" accept=".xlsx,.xls" required class="text-sm">
            <x-secondary-button type="submit">Impor</x-secondary-button>
        </form>
    </div>
    <x-input-error :messages="$errors->get('file')" style="margin-top: 0.5rem;" />
</div>
