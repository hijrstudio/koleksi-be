{{-- Pengaturan pendaftaran & harga kegiatan. Memakai $event, $inputClass, $borderClass, $labelClass dari form. --}}
@php
    $fields = [
        ['price_adult', 'Harga (Rp)', 'Per orang. Isi 0 kalau gratis.', true],
        ['price_child', 'Harga anak (Rp)', 'Kosongkan bila sama dengan dewasa. Balita selalu Rp 0.', false],
        ['quota', 'Kuota peserta', 'Kosongkan bila tidak dibatasi. Semua peserta dihitung.', false],
        ['child_max_age', 'Anak: di bawah usia (tahun)', 'Peserta tepat di usia ini dihitung dewasa.', true],
        ['toddler_max_age', 'Balita: di bawah usia (tahun)', 'Gratis. Usia dihitung pada tanggal mulai kegiatan.', true],
    ];
    $defaults = ['price_adult' => 0, 'child_max_age' => 12, 'toddler_max_age' => 5];
    $ageOnly = ['price_child', 'child_max_age', 'toddler_max_age'];   // hanya untuk harga per kategori usia
    $byAge = (bool) old('price_by_age', $event->price_by_age ?? true);
    $isOpen = (bool) old('registration_open', $event->registration_open);
@endphp

<div class="rounded-xl border border-gray-200 p-5 dark:border-gray-800" x-data="{ open: @js($isOpen), byAge: @js($byAge) }">
    <input type="hidden" name="registration_open" value="0" />
    <label class="flex cursor-pointer items-start gap-3">
        <input type="checkbox" name="registration_open" value="1" x-model="open" class="accent-brand-500 mt-0.5 h-4 w-4" />
        <span>
            <span class="block text-sm font-medium text-gray-700 dark:text-gray-300">Buka pendaftaran & pembayaran di website</span>
            <span class="mt-0.5 block text-theme-xs text-gray-500 dark:text-gray-400">
                Member yang login bisa mendaftarkan dirinya dan keluarga, lalu membayar dengan QRIS. Perubahan harga tidak mengubah pendaftaran yang sudah ada.
            </span>
        </span>
    </label>

    <div x-show="open" x-cloak class="mt-5 grid grid-cols-1 gap-6 md:grid-cols-2 xl:grid-cols-3">
        <fieldset class="md:col-span-2 xl:col-span-3">
            <legend class="{{ $labelClass }}">Jenis harga</legend>
            <div class="flex flex-col gap-3 sm:flex-row sm:gap-8">
                @foreach ([
                    [1, 'Per kategori usia', 'Dewasa, anak, dan balita. Cocok untuk touring & acara keluarga.'],
                    [0, 'Satu harga per orang', 'Usia tidak ditanyakan. Cocok untuk workshop & seminar.'],
                ] as [$value, $label, $hint])
                    <label class="flex cursor-pointer items-start gap-3">
                        <input type="radio" name="price_by_age" value="{{ $value }}" @checked($byAge === (bool) $value)
                            @change="byAge = {{ $value ? 'true' : 'false' }}" class="accent-brand-500 mt-0.5 h-4 w-4" />
                        <span>
                            <span class="block text-sm text-gray-700 dark:text-gray-300">{{ $label }}</span>
                            <span class="block text-theme-xs text-gray-500 dark:text-gray-400">{{ $hint }}</span>
                        </span>
                    </label>
                @endforeach
            </div>
        </fieldset>

        @foreach ($fields as [$name, $label, $hint, $required])
            <div @if (in_array($name, $ageOnly, true)) x-show="byAge" @endif>
                <label for="{{ $name }}" class="{{ $labelClass }}"><span @if ($name === 'price_adult') x-text="byAge ? 'Harga dewasa (Rp)' : 'Harga per orang (Rp)'" @endif>{{ $label }}</span>@if ($required)<span class="text-error-500">*</span>@endif</label>
                <input type="number" id="{{ $name }}" name="{{ $name }}" min="0" step="1" inputmode="numeric"
                    value="{{ old($name, $event->{$name} ?? ($defaults[$name] ?? '')) }}" class="{{ $inputClass }} {{ $borderClass($name) }}" />
                <p class="mt-1.5 text-theme-xs text-gray-500 dark:text-gray-400">{{ $hint }}</p>
                @error($name)
                    <p class="text-error-500 mt-1.5 text-theme-xs">{{ $message }}</p>
                @enderror
            </div>
        @endforeach

        <div>
            <x-form.date-picker id="registration_closes_at" name="registration_closes_at" label="Batas akhir pendaftaran"
                :defaultDate="old('registration_closes_at', $event->registration_closes_at?->format('Y-m-d'))"
                altFormat="j F Y" locale="id" placeholder="Kosongkan = sehari sebelum kegiatan"
                :invalid="$errors->has('registration_closes_at')" />
            <p class="mt-1.5 text-theme-xs text-gray-500 dark:text-gray-400">Pendaftaran ditutup pukul 23.59 WIB di tanggal ini.</p>
            @error('registration_closes_at')
                <p class="text-error-500 mt-1.5 text-theme-xs">{{ $message }}</p>
            @enderror
        </div>

        <div class="md:col-span-2 xl:col-span-3">
            <input type="hidden" name="shirt_size_enabled" value="0" />
            <label class="flex cursor-pointer items-center gap-3 text-sm text-gray-700 dark:text-gray-300">
                <input type="checkbox" name="shirt_size_enabled" value="1" @checked(old('shirt_size_enabled', $event->shirt_size_enabled)) class="accent-brand-500 h-4 w-4" />
                Tanyakan ukuran kaos setiap peserta
            </label>
        </div>
    </div>
</div>
