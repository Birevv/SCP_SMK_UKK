@php
    $rawPaths = [];
    if (isset($photoPaths) && is_array($photoPaths)) {
        $rawPaths = $photoPaths;
    } elseif (isset($photoPath) && is_string($photoPath) && trim($photoPath) !== '') {
        $rawPaths = [$photoPath];
    }

    $items = [];
    foreach ($rawPaths as $idx => $raw) {
        if (! is_string($raw) || trim($raw) === '') {
            continue;
        }
        $normalized = ltrim(str_replace('\\', '/', trim($raw)), '/');
        $isPdf = str_ends_with(strtolower($normalized), '.pdf');
        $photoUrl = str_starts_with($normalized, 'http://') || str_starts_with($normalized, 'https://')
            ? $normalized
            : (str_starts_with($normalized, 'storage/') ? asset($normalized) : asset('storage/'.$normalized));
        $downloadHref = isset($downloadUrlBuilder) && is_callable($downloadUrlBuilder)
            ? $downloadUrlBuilder($idx, $normalized)
            : (($idx === 0 && isset($downloadUrl)) ? $downloadUrl : $photoUrl);

        $items[] = [
            'index' => $idx,
            'normalized' => $normalized,
            'isPdf' => $isPdf,
            'url' => $photoUrl,
            'downloadHref' => $downloadHref,
            'fileName' => basename($normalized) ?: 'bukti-foto.jpg',
        ];
    }
    $totalCount = count($items);
@endphp

<div class="space-y-5">
    @if($totalCount === 0)
        <div class="rounded-lg border border-dashed border-gray-300 dark:border-gray-700 p-6 text-center text-sm text-gray-500 dark:text-gray-400">
            Tidak ada file foto yang tersimpan pada data ini.
        </div>
    @else
        @foreach($items as $item)
            <div class="space-y-3 @if($totalCount > 1 && !$loop->last) pb-5 border-b border-gray-200 dark:border-gray-700 @endif">
                @if($totalCount > 1)
                    <div class="flex items-center justify-between text-xs font-semibold text-gray-600 dark:text-gray-300">
                        <span>Foto {{ $loop->iteration }} dari {{ $totalCount }}</span>
                        <span class="font-mono text-[11px] text-gray-400 truncate max-w-[220px]">{{ $item['fileName'] }}</span>
                    </div>
                @endif

                @if($item['isPdf'])
                    <div class="flex flex-col items-center justify-center rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 p-6 text-center">
                        <svg class="h-12 w-12 text-rose-500 mb-2" aria-hidden="true" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z" />
                        </svg>
                        <p class="text-sm font-semibold text-gray-900 dark:text-gray-100">Dokumen Lampiran PDF</p>
                        <p class="text-xs text-gray-500 dark:text-gray-400 mt-1 break-all">{{ $item['fileName'] }}</p>
                    </div>
                @else
                    <div class="overflow-hidden rounded-xl border border-gray-200 dark:border-gray-700 bg-slate-950 flex items-center justify-center">
                        <img
                            src="{{ $item['url'] }}"
                            alt="{{ ($caption ?? 'Bukti Foto').($totalCount > 1 ? ' '.$loop->iteration : '') }}"
                            class="max-h-[65vh] w-full object-contain"
                        />
                    </div>
                @endif

                <div class="scp-cam-preview-links" style="justify-content: space-between; margin-top: 0.5rem;">
                    <a
                        href="{{ $item['url'] }}"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="scp-cam-link-chip scp-cam-link-chip--primary"
                    >
                        <svg class="h-4 w-4 shrink-0" aria-hidden="true" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 003 8.25v10.5A2.25 2.25 0 005.25 21h10.5A2.25 2.25 0 0018 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25" />
                        </svg>
                        <span>Buka Ukuran Penuh</span>
                    </a>

                    <a
                        href="{{ $item['downloadHref'] }}"
                        @if($item['downloadHref'] === $item['url']) download="{{ $item['fileName'] }}" @endif
                        class="scp-btn-cam-primary"
                    >
                        <svg class="h-4 w-4 shrink-0" aria-hidden="true" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3" />
                        </svg>
                        <span>{{ $item['isPdf'] ? 'Unduh PDF' : 'Simpan / Download Foto' }}</span>
                    </a>
                </div>
            </div>
        @endforeach
    @endif
</div>
