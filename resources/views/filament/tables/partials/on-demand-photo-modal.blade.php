@php
    $normalized = is_string($photoPath ?? null) ? ltrim(str_replace('\\', '/', trim($photoPath)), '/') : '';
    $isPdf = $normalized !== '' && str_ends_with(strtolower($normalized), '.pdf');
    $photoUrl = $normalized !== ''
        ? (str_starts_with($normalized, 'http://') || str_starts_with($normalized, 'https://')
            ? $normalized
            : (str_starts_with($normalized, 'storage/') ? asset($normalized) : asset('storage/'.$normalized)))
        : null;
    $downloadHref = $downloadUrl ?? $photoUrl;
    $fileName = $normalized !== '' ? basename($normalized) : 'bukti-foto.jpg';
@endphp

<div class="space-y-4">
    @if(! $photoUrl)
        <div class="rounded-lg border border-dashed border-gray-300 dark:border-gray-700 p-6 text-center text-sm text-gray-500 dark:text-gray-400">
            Tidak ada file foto yang tersimpan pada data ini.
        </div>
    @elseif($isPdf)
        <div class="flex flex-col items-center justify-center rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 p-6 text-center">
            <svg class="h-12 w-12 text-rose-500 mb-2" aria-hidden="true" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z" />
            </svg>
            <p class="text-sm font-semibold text-gray-900 dark:text-gray-100">Dokumen Lampiran PDF</p>
            <p class="text-xs text-gray-500 dark:text-gray-400 mt-1 break-all">{{ $fileName }}</p>
        </div>
    @else
        <div class="overflow-hidden rounded-xl border border-gray-200 dark:border-gray-700 bg-slate-950 flex items-center justify-center">
            <img
                src="{{ $photoUrl }}"
                alt="{{ $caption ?? 'Bukti Foto' }}"
                class="max-h-[70vh] w-full object-contain"
            />
        </div>
    @endif

    @if($photoUrl)
        <div class="flex items-center justify-between gap-3 flex-wrap pt-1">
            <a
                href="{{ $photoUrl }}"
                target="_blank"
                rel="noopener noreferrer"
                class="inline-flex items-center gap-1.5 text-xs font-semibold text-primary-600 hover:text-primary-700 dark:text-primary-400 cursor-pointer"
            >
                <svg class="h-4 w-4" aria-hidden="true" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 003 8.25v10.5A2.25 2.25 0 005.25 21h10.5A2.25 2.25 0 0018 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25" />
                </svg>
                <span>Buka Ukuran Penuh</span>
            </a>

            <a
                href="{{ $downloadHref }}"
                @if($downloadHref === $photoUrl) download="{{ $fileName }}" @endif
                class="inline-flex items-center gap-1.5 rounded-lg bg-primary-600 hover:bg-primary-700 px-3.5 py-2 text-xs font-semibold text-white shadow-sm transition cursor-pointer"
            >
                <svg class="h-4 w-4" aria-hidden="true" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3" />
                </svg>
                <span>{{ $isPdf ? 'Unduh PDF' : 'Simpan / Download Foto' }}</span>
            </a>
        </div>
    @endif
</div>
