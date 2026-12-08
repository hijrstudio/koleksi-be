@extends('layouts.app')

@php
    use App\Services\SiteContact;

    $inputClass = 'shadow-theme-xs focus:border-brand-300 focus:ring-brand-500/10 dark:focus:border-brand-800 h-11 w-full rounded-lg border bg-transparent px-4 py-2.5 text-sm text-gray-800 placeholder:text-gray-400 focus:ring-3 focus:outline-hidden dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-white/30';
    $border = fn (string $f) => $errors->has($f) ? 'border-error-500' : 'border-gray-300 dark:border-gray-700';
    $labelClass = 'mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-400';
    $phones = old('phones', $contact['phones']);
    $phones = array_values(array_map(fn ($p) => [
        'number' => (string) ($p['number'] ?? ''),
        'label' => (string) ($p['label'] ?? ''),
        'whatsapp' => (bool) ($p['whatsapp'] ?? false),
    ], is_array($phones) ? $phones : []));
    $socials = [
        'instagram' => ['Instagram', 'https://www.instagram.com/koleksi.evclub'],
        'linkedin' => ['LinkedIn', 'https://www.linkedin.com/company/...'],
        'tiktok' => ['TikTok', 'https://www.tiktok.com/@...'],
        'youtube' => ['YouTube', 'https://www.youtube.com/@...'],
    ];
    $canUpdate = auth()->user()->can('site-settings.update');
@endphp

@section('content')
    <x-common.page-breadcrumb :pageTitle="$title" />

    @include('pages.cms.forum-discussions.partials.flash')

    <form method="POST" action="{{ route('site-contact.update') }}"
        class="rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
        @csrf
        @method('PUT')

        <fieldset @disabled(! $canUpdate) class="space-y-8 px-5 py-6 sm:px-6">
            <p class="text-theme-sm text-gray-500 dark:text-gray-400">
                Tampil di footer website (Sekretariat &amp; Ikuti Kami), termasuk footer halaman Panduan Praktis, Berita, Forum dan Galeri.
                Perubahan tampil di website dalam beberapa menit.
            </p>

            <!-- Sekretariat -->
            <section class="space-y-5">
                <h3 class="text-base font-semibold text-gray-800 dark:text-white/90">Sekretariat</h3>
                <div>
                    <label for="address" class="{{ $labelClass }}">Alamat<span class="text-error-500">*</span></label>
                    <textarea id="address" name="address" rows="2" required maxlength="300"
                        class="{{ $inputClass }} h-auto {{ $border('address') }}">{{ old('address', $contact['address']) }}</textarea>
                    @error('address')
                        <p class="text-error-500 mt-1.5 text-theme-xs">{{ $message }}</p>
                    @enderror
                </div>
                <div class="max-w-md">
                    <label for="email" class="{{ $labelClass }}">E-mail</label>
                    <input type="email" id="email" name="email" maxlength="120" value="{{ old('email', $contact['email']) }}"
                        placeholder="halo@koleksi.club" class="{{ $inputClass }} {{ $border('email') }}" />
                    @error('email')
                        <p class="text-error-500 mt-1.5 text-theme-xs">{{ $message }}</p>
                    @enderror
                </div>

                <!-- Nomor HP (repeater) -->
                <div x-data="{ phones: @js($phones), max: {{ SiteContact::MAX_PHONES }} }">
                    <span class="{{ $labelClass }}">Nomor HP</span>
                    <div class="space-y-3">
                        <template x-for="(phone, i) in phones" :key="i">
                            <div class="flex flex-col gap-2 rounded-xl border border-gray-100 p-3 sm:flex-row sm:items-center dark:border-gray-800">
                                <input type="text" :name="`phones[${i}][number]`" x-model="phone.number" maxlength="20" placeholder="0818 700 111"
                                    class="{{ $inputClass }} sm:w-56 border-gray-300 dark:border-gray-700" />
                                <input type="text" :name="`phones[${i}][label]`" x-model="phone.label" maxlength="40" placeholder="Label (opsional), mis. Sekretariat"
                                    class="{{ $inputClass }} sm:flex-1 border-gray-300 dark:border-gray-700" />
                                <label class="flex shrink-0 items-center gap-2 text-sm text-gray-700 dark:text-gray-400">
                                    <input type="hidden" :name="`phones[${i}][whatsapp]`" value="0" />
                                    <input type="checkbox" :name="`phones[${i}][whatsapp]`" value="1" x-model="phone.whatsapp" class="accent-brand-500 h-4 w-4" />
                                    WhatsApp
                                </label>
                                <button type="button" @click="phones.splice(i, 1)" aria-label="Hapus nomor"
                                    class="h-11 shrink-0 rounded-lg border border-gray-300 px-3 text-sm text-gray-500 hover:text-error-600 dark:border-gray-700 dark:text-gray-400">✕</button>
                            </div>
                        </template>
                        <button type="button" x-show="phones.length < max" @click="phones.push({ number: '', label: '', whatsapp: false })"
                            class="text-brand-500 hover:text-brand-600 text-sm font-medium">+ Tambah nomor</button>
                    </div>
                    <p class="mt-1.5 text-theme-xs text-gray-500 dark:text-gray-400">
                        Maksimal {{ SiteContact::MAX_PHONES }} nomor. Nomor bisa diklik untuk menelepon; centang WhatsApp agar membuka chat WhatsApp.
                    </p>
                    @foreach ($errors->get('phones*') as $messages)
                        @foreach ((array) $messages as $message)
                            <p class="text-error-500 mt-1.5 text-theme-xs">{{ $message }}</p>
                        @endforeach
                    @endforeach
                </div>
            </section>

            <!-- Sosial media -->
            <section class="space-y-5">
                <div>
                    <h3 class="text-base font-semibold text-gray-800 dark:text-white/90">Ikuti Kami (sosial media)</h3>
                    <p class="mt-1 text-theme-xs text-gray-500 dark:text-gray-400">Isi URL lengkap akun KOLEKSI. Kosongkan untuk menyembunyikan ikonnya di website.</p>
                </div>
                <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                    @foreach ($socials as $key => [$label, $placeholder])
                        <div>
                            <label for="social-{{ $key }}" class="{{ $labelClass }}">{{ $label }}</label>
                            <input type="url" id="social-{{ $key }}" name="socials[{{ $key }}]" maxlength="255"
                                value="{{ old("socials.{$key}", $contact['socials'][$key] ?? '') }}" placeholder="{{ $placeholder }}"
                                class="{{ $inputClass }} {{ $border("socials.{$key}") }}" />
                            @error("socials.{$key}")
                                <p class="text-error-500 mt-1.5 text-theme-xs">{{ $message }}</p>
                            @enderror
                        </div>
                    @endforeach
                </div>
            </section>
        </fieldset>

        @if ($canUpdate)
            <div class="flex justify-end border-t border-gray-100 px-5 py-4 sm:px-6 dark:border-gray-800">
                <button type="submit" class="bg-brand-500 shadow-theme-xs hover:bg-brand-600 inline-flex h-11 items-center rounded-lg px-5 text-sm font-medium text-white">
                    Simpan
                </button>
            </div>
        @endif
    </form>
@endsection
