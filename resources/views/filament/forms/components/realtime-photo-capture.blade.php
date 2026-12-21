<x-filament-forms::field-wrapper :field="$field" label-tag="div">
    @php
        $statePath = $getStatePath();
        $rawState = $getState();
        $isMultiple = method_exists($field, 'isMultiple') ? $field->isMultiple() : false;
        $maxFiles = method_exists($field, 'getMaxFiles') ? $field->getMaxFiles() : 1;

        $resolvePhotoUrl = static function (string $path): string {
            $normalizedPath = str_replace('\\', '/', trim($path));
            if (str_starts_with($normalizedPath, 'http://') || str_starts_with($normalizedPath, 'https://')) {
                return $normalizedPath;
            }
            if (str_starts_with($normalizedPath, '/storage/')) {
                return asset(ltrim($normalizedPath, '/'));
            }
            if (str_starts_with($normalizedPath, 'storage/')) {
                return asset($normalizedPath);
            }

            return asset('storage/' . ltrim($normalizedPath, '/'));
        };

        $rawList = [];
        if (is_array($rawState)) {
            foreach ($rawState as $entry) {
                if (is_string($entry) && trim($entry) !== '') {
                    $rawList[] = trim($entry);
                }
            }
        } elseif (is_string($rawState) && trim($rawState) !== '') {
            $rawList[] = trim($rawState);
        }

        $formatBytes = static function (?int $bytes): ?string {
            if ($bytes === null || $bytes <= 0) {
                return null;
            }
            if ($bytes < 1024) {
                return $bytes . ' B';
            }
            if ($bytes < 1048576) {
                return round($bytes / 1024, 1) . ' KB';
            }

            return round($bytes / 1048576, 2) . ' MB';
        };

        $initialItems = [];
        foreach (array_slice(array_values(array_unique($rawList)), 0, max(1, $maxFiles)) as $p) {
            $cleanRel = ltrim(str_replace('\\', '/', $p), '/');
            if (str_starts_with($cleanRel, 'storage/')) {
                $cleanRel = substr($cleanRel, strlen('storage/'));
            }
            $fileSize = null;
            try {
                if (\Illuminate\Support\Facades\Storage::disk('public')->exists($cleanRel)) {
                    $fileSize = \Illuminate\Support\Facades\Storage::disk('public')->size($cleanRel);
                }
            } catch (\Throwable) {
                $fileSize = null;
            }

            $initialItems[] = [
                'path' => $p,
                'url' => $resolvePhotoUrl($p),
                'isPdf' => str_ends_with(strtolower($p), '.pdf') || str_contains(strtolower($p), '.pdf'),
                'filename' => basename(str_replace('\\', '/', $p)),
                'sizeFormatted' => $formatBytes($fileSize),
                'revealed' => false,
                'timestamp' => null,
                'locationLabel' => null,
            ];
        }

        $initialState = $initialItems[0]['path'] ?? null;
        $initialUrl = $initialItems[0]['url'] ?? null;
        $isPdf = $initialItems[0]['isPdf'] ?? false;
        $directory = method_exists($field, 'getDirectory') ? $field->getDirectory() : 'journal_photos';
        $maxSizeKb = method_exists($field, 'getMaxSize') ? $field->getMaxSize() : 5120;
        $enableWatermark = method_exists($field, 'getEnableWatermark') ? $field->getEnableWatermark() : true;
        $defaultFacing = method_exists($field, 'getDefaultFacingMode') ? $field->getDefaultFacingMode() : 'environment';
        $captureType = method_exists($field, 'getCaptureType') ? $field->getCaptureType() : 'journal';
        $isDisabled = $isDisabled();
    @endphp

    <div
        wire:ignore
        x-data="scpInlineCameraComponent({
            wire: $wire,
            statePath: @js($statePath),
            initialValue: @js(is_string($initialState) ? $initialState : null),
            initialUrl: @js($initialUrl),
            initialItems: @js($initialItems),
            isMultiple: @js($isMultiple),
            maxFiles: @js($maxFiles),
            uploadUrl: @js(route('admin.journals.upload-realtime-photo')),
            reverseGeocodeUrl: @js(route('admin.journals.reverse-geocode')),
            csrfToken: @js(csrf_token()),
            directory: @js($directory),
            maxSizeKb: @js($maxSizeKb),
            enableWatermark: @js($enableWatermark),
            defaultFacingMode: @js($defaultFacing),
            captureType: @js($captureType),
            isDisabled: @js($isDisabled),
        })"
        x-init="initComponent()"
        data-initial-photo="{{ $initialState ?? '' }}"
        class="scp-cam-wrapper"
    >
        {{-- Hidden Input for Form State Reflection --}}
        <input type="hidden" name="{{ $statePath }}" :value="photoValue || ''" />

        {{-- Hidden Canvas for Snapshot Capture & Watermarking --}}
        <canvas x-ref="snapshotCanvasRef" style="display: none;"></canvas>

        {{-- Main Inline Card (Directly embedded in form, no modal) --}}
        <div class="scp-cam-inline-card">

            {{-- 1. KONDISI SUDAH ADA FOTO / LAMPIRAN (PREVIEW HASIL FOTO REALTIME ATAU DOKUMEN) --}}
            <div x-show="hasItem && !isAddingMore" x-cloak>
                <div class="scp-cam-inline-header">
                    <div class="scp-cam-inline-title">
                        <svg class="h-4 w-4 text-emerald-600 dark:text-emerald-400" aria-hidden="true" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        <span>{{ $captureType === 'leave_request' ? 'Lampiran Bukti Perizinan' : ($captureType === 'pkl_journal' ? 'Bukti Foto Kegiatan PKL' : ($captureType === 'pkl_monitoring' ? 'Bukti Foto Monitoring PKL' : 'Bukti Foto Kegiatan Pembelajaran')) }}</span>
                        <span
                            x-show="isMultiple"
                            class="ml-1.5 inline-flex items-center rounded-md bg-emerald-50 dark:bg-emerald-950/50 px-2 py-0.5 text-[11px] font-semibold text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800"
                            x-text="`${items.length} / ${maxFiles} Foto`"
                        ></span>
                    </div>
                    <div class="flex items-center gap-2 flex-wrap justify-end">
                        <div class="flex flex-col items-end gap-0.5 text-right" x-show="capturedTimestamp || capturedLocationLabel">
                            <span class="text-xs text-gray-600 dark:text-gray-300 font-mono" x-show="capturedTimestamp" x-text="capturedTimestamp"></span>
                            <span class="text-[11px] text-gray-500 dark:text-gray-400 font-mono" x-show="capturedLocationLabel" x-text="capturedLocationLabel"></span>
                        </div>
                        @if(! $isPdf)
                            <button
                                type="button"
                                x-show="itemUrl"
                                @click="toggleSavedPhoto()"
                                class="scp-cam-link-chip scp-cam-link-chip--neutral"
                            >
                                <svg x-show="!isPhotoRevealed" class="h-4 w-4 shrink-0" aria-hidden="true" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                </svg>
                                <svg x-show="isPhotoRevealed" class="h-4 w-4 shrink-0" aria-hidden="true" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" />
                                </svg>
                                <span x-text="isPhotoRevealed ? 'Sembunyikan Gambar' : 'Tampilkan Gambar'"></span>
                            </button>
                        @endif
                    </div>
                </div>

                {{-- Daftar file foto gaya Google Form (nama file, ukuran, lihat, hapus) --}}
                <div
                    x-show="items.length > 0"
                    class="mb-3 space-y-2"
                >
                    <template x-for="(item, idx) in items" :key="(item.path || 'item') + '-' + idx">
                        <div
                            class="flex items-center justify-between gap-3 rounded-xl border px-3 py-2.5 transition"
                            :class="activeIndex === idx && isPhotoRevealed
                                ? 'border-primary-500 bg-primary-50/50 dark:bg-primary-950/30'
                                : 'border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900'"
                        >
                            <div class="flex items-center gap-3 min-w-0 flex-1">
                                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-emerald-50 dark:bg-emerald-950/50 text-emerald-600 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-800">
                                    <svg x-show="!item.isPdf" class="h-5 w-5" aria-hidden="true" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.409a2.25 2.25 0 013.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 001.5-1.5V6a1.5 1.5 0 00-1.5-1.5H3.75A1.5 1.5 0 002.25 6v12a1.5 1.5 0 001.5 1.5zm10.5-11.25h.008v.008h-.008V8.25zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0z" />
                                    </svg>
                                    <svg x-show="item.isPdf" class="h-5 w-5 text-rose-500" aria-hidden="true" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z" />
                                    </svg>
                                </div>
                                <div class="min-w-0 flex-1">
                                    <p class="text-xs font-semibold text-gray-900 dark:text-gray-100 truncate m-0" x-text="item.filename || ('Foto ' + (idx + 1))"></p>
                                    <div class="flex items-center gap-2 text-[11px] text-gray-500 dark:text-gray-400 mt-0.5 flex-wrap">
                                        <span x-show="item.sizeFormatted" class="font-mono font-medium" x-text="item.sizeFormatted"></span>
                                        <span x-show="item.sizeFormatted && item.timestamp">&bull;</span>
                                        <span x-show="item.timestamp" class="font-mono" x-text="item.timestamp"></span>
                                        <span x-show="!item.sizeFormatted && !item.timestamp" x-text="item.isPdf ? 'Dokumen PDF' : 'Foto tersimpan'"></span>
                                    </div>
                                </div>
                            </div>

                            <div class="flex items-center gap-1.5 shrink-0">
                                <button
                                    type="button"
                                    @click="toggleItemPreview(idx)"
                                    class="scp-cam-link-chip scp-cam-link-chip--neutral cursor-pointer"
                                >
                                    <svg class="h-3.5 w-3.5 shrink-0" aria-hidden="true" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                    </svg>
                                    <span x-text="(activeIndex === idx && isPhotoRevealed) ? 'Tutup' : 'Lihat'"></span>
                                </button>

                                <button
                                    x-show="!isDisabled"
                                    type="button"
                                    @click="removeItemAt(idx)"
                                    aria-label="Hapus foto ini"
                                    title="Hapus foto ini"
                                    class="inline-flex items-center justify-center rounded-lg border border-rose-200 dark:border-rose-800 bg-rose-50 dark:bg-rose-950/40 px-2.5 py-1.5 text-xs font-semibold text-rose-600 dark:text-rose-400 hover:bg-rose-100 dark:hover:bg-rose-950/70 cursor-pointer min-h-[34px]"
                                >
                                    &times;
                                </button>
                            </div>
                        </div>
                    </template>
                </div>

                {{-- Preview Display Screen (On-Demand untuk foto tersimpan dari server) --}}
                @if($isPdf)
                    <div class="scp-cam-inline-viewport" style="aspect-ratio: 16 / 9; max-height: 380px;">
                        <div class="flex flex-col items-center justify-center h-full p-6 text-center bg-gray-50 dark:bg-gray-900 rounded-lg">
                            <svg class="w-14 h-14 text-rose-500 mb-2" aria-hidden="true" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z" />
                            </svg>
                            <span class="font-semibold text-sm text-gray-800 dark:text-gray-200">Berkas Dokumen Lampiran (PDF)</span>
                            <span class="text-xs text-gray-500 dark:text-gray-400 mt-1 mb-3">{{ basename($initialState) }}</span>
                            <a href="{{ $initialUrl }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-primary-600 hover:bg-primary-700 text-white text-xs font-medium shadow-sm transition cursor-pointer">
                                <svg class="w-4 h-4" aria-hidden="true" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" /></svg>
                                Buka / Unduh Dokumen PDF
                            </a>
                        </div>
                    </div>
                @else
                    {{-- Kondisi foto tersimpan belum dibuka (single-photo mode): tampilkan kartu on-demand --}}
                    <div
                        x-show="!isMultiple && !isPhotoRevealed"
                        class="scp-cam-saved-box"
                    >
                        <div class="scp-cam-saved-icon">
                            <svg class="h-5 w-5" aria-hidden="true" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.409a2.25 2.25 0 013.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 001.5-1.5V6a1.5 1.5 0 00-1.5-1.5H3.75A1.5 1.5 0 002.25 6v12a1.5 1.5 0 001.5 1.5zm10.5-11.25h.008v.008h-.008V8.25zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0z" />
                            </svg>
                        </div>
                        <p class="scp-cam-saved-title">Foto Bukti Tersimpan</p>
                        <p class="scp-cam-saved-desc">
                            Klik tombol di bawah untuk mengunduh dan menampilkan foto bukti.
                        </p>
                        <div class="scp-cam-saved-actions">
                            <button
                                type="button"
                                @click="revealSavedPhoto()"
                                class="scp-btn-cam-primary"
                            >
                                <svg class="h-4 w-4 shrink-0" aria-hidden="true" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                </svg>
                                <span>Download &amp; Tampilkan Foto</span>
                            </button>

                            <a
                                :href="itemUrl"
                                download
                                class="scp-btn-cam-secondary"
                            >
                                <svg class="h-4 w-4 shrink-0" aria-hidden="true" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3" />
                                </svg>
                                <span>Simpan File</span>
                            </a>
                        </div>
                    </div>

                    {{-- Kondisi foto sudah diklik / baru saja dijepret dari kamera --}}
                    <template x-if="isPhotoRevealed && itemUrl">
                        <div
                            class="scp-cam-inline-viewport relative"
                            style="aspect-ratio: 16 / 9; max-height: 380px;"
                        >
                            <div
                                x-show="isPhotoLoading"
                                class="scp-cam-loading-overlay"
                            >
                                <div class="scp-cam-spinner"></div>
                                <p class="scp-cam-loading-text">Mengunduh Foto...</p>
                            </div>

                            <div
                                x-show="photoLoadError && !isPhotoLoading"
                                class="scp-cam-photo-error"
                            >
                                <p class="font-medium m-0">Gagal memuat foto dari server.</p>
                                <button
                                    type="button"
                                    @click="revealSavedPhoto()"
                                    class="scp-btn-cam-secondary"
                                >
                                    Coba Lagi
                                </button>
                            </div>

                            <img
                                :src="itemUrl"
                                x-init="$nextTick(() => { if ($el.complete && $el.naturalWidth > 0) { isPhotoLoading = false; photoLoadError = false; } })"
                                x-on:load="isPhotoLoading = false; photoLoadError = false"
                                x-on:error="isPhotoLoading = false; photoLoadError = true"
                                alt="Bukti Foto Realtime"
                                class="scp-cam-inline-video"
                                style="object-fit: contain; background-color: #020617;"
                            />
                        </div>
                    </template>
                @endif

                {{-- Action / Info Links & Buttons --}}
                <div class="scp-cam-preview-footer" x-show="isPhotoRevealed || !isDisabled">
                    @if(! $isPdf)
                        <div class="scp-cam-preview-links" x-show="isPhotoRevealed && itemUrl" x-cloak>
                            <a
                                :href="itemUrl"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="scp-cam-link-chip scp-cam-link-chip--primary"
                            >
                                <svg class="h-4 w-4 shrink-0" aria-hidden="true" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 003 8.25v10.5A2.25 2.25 0 005.25 21h10.5A2.25 2.25 0 0018 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25" />
                                </svg>
                                <span>Lihat Foto Ukuran Penuh</span>
                            </a>

                            <a
                                :href="itemUrl"
                                download
                                class="scp-cam-link-chip scp-cam-link-chip--neutral"
                            >
                                <svg class="h-4 w-4 shrink-0" aria-hidden="true" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3" />
                                </svg>
                                <span>Download File</span>
                            </a>

                            <button
                                type="button"
                                @click="hideSavedPhoto()"
                                class="scp-cam-link-chip scp-cam-link-chip--neutral"
                            >
                                <svg class="h-4 w-4 shrink-0" aria-hidden="true" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" />
                                </svg>
                                <span>Sembunyikan Gambar</span>
                            </button>
                        </div>
                    @endif

                    @if(! $isDisabled)
                    <div class="scp-cam-inline-controls" x-show="!isDisabled">
                        <button
                            x-show="isMultiple && items.length < maxFiles"
                            type="button"
                            @click="startAddingPhoto()"
                            class="scp-btn-cam-primary"
                        >
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                            </svg>
                            <span x-text="`Tambah Foto (${items.length}/${maxFiles})`"></span>
                        </button>

                        <button
                            type="button"
                            @click="retakePhoto()"
                            class="scp-btn-cam-secondary"
                        >
                            <svg class="h-4 w-4 text-gray-600 dark:text-gray-300" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99" />
                            </svg>
                            <span x-text="isMultiple && items.length > 1 ? 'Ganti Foto Ini' : 'Ambil Ulang Foto'"></span>
                        </button>

                        <button
                            type="button"
                            @click="removeItem()"
                            class="scp-btn-cam-danger"
                        >
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" />
                            </svg>
                            <span x-text="isMultiple && items.length > 1 ? 'Hapus Foto Ini' : 'Hapus'"></span>
                        </button>
                    </div>
                    @endif
                </div>
            </div>

            {{-- KONDISI READONLY / DISABLED DAN BELUM ADA FOTO --}}
            @if($isDisabled && ! $initialUrl)
                <div class="p-4 text-center rounded-lg bg-gray-50 dark:bg-gray-900 border border-dashed border-gray-300 dark:border-gray-700">
                    <p class="text-xs text-gray-500 dark:text-gray-400">Tidak ada bukti foto / dokumen perizinan yang dilampirkan.</p>
                </div>
            @endif

            {{-- 2. KONDISI KAMERA LANGSUNG DITAMPILKAN DI HALAMAN (HANYA SAAT FORM EDIT/CREATE DAN TIDAK ADA FOTO ATAU TAMBAH FOTO) --}}
            @if(! $isDisabled)
            <div x-show="!hasItem || isAddingMore" x-cloak>
                <div class="scp-cam-inline-header">
                    <div class="scp-cam-inline-title">
                        <svg class="h-4 w-4 text-primary-600 dark:text-primary-400" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6.827 6.175A2.31 2.31 0 015.186 7.23c-.38.054-.757.112-1.134.175C2.999 7.58 2.25 8.507 2.25 9.574V18a2.25 2.25 0 002.25 2.25h15A2.25 2.25 0 0021.75 18V9.574c0-1.067-.75-1.994-1.802-2.169a47.865 47.865 0 00-1.134-.175 2.31 2.31 0 01-1.64-1.055l-.822-1.316a2.192 2.192 0 00-1.736-1.039 48.774 48.774 0 00-5.232 0 2.192 2.192 0 00-1.736 1.039l-.821 1.316z" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 12.75a4.5 4.5 0 11-9 0 4.5 4.5 0 019 0zM18.75 10.5h.008v.008h-.008V10.5z" />
                        </svg>
                        <span x-text="captureType === 'leave_request' ? 'Foto Surat Izin / Sakit (Realtime)' : (captureType === 'pkl_journal' ? 'Bukti Foto Kegiatan PKL (Realtime)' : (captureType === 'pkl_monitoring' ? 'Bukti Foto Monitoring PKL (Realtime)' : 'Bukti Foto Kegiatan Pembelajaran (Realtime)'))"></span>
                        <span
                            x-show="isMultiple"
                            class="ml-1.5 text-xs font-semibold text-gray-500 dark:text-gray-400"
                            x-text="`(${items.length}/${maxFiles})`"
                        ></span>
                    </div>

                    <div class="flex items-center gap-2">
                        {{-- Tombol batal saat sedang menambah foto ke-2..5 --}}
                        <button
                            x-show="isAddingMore && items.length > 0"
                            type="button"
                            @click="cancelAddingPhoto()"
                            class="scp-cam-link-chip scp-cam-link-chip--neutral"
                        >
                            <span>Kembali ke Daftar Foto</span>
                        </button>

                        {{-- Info mode kamera saat streaming --}}
                        <div class="flex items-center gap-2" x-show="isStreaming">
                            <span class="inline-flex items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400 font-medium">
                                <span class="h-2 w-2 rounded-full bg-emerald-500"></span>
                                <span x-text="currentFacingMode === 'environment' ? 'Kamera Belakang' : 'Kamera Depan'"></span>
                            </span>
                        </div>
                    </div>
                </div>

                {{-- Status Geolocation GPS untuk Watermark Foto --}}
                @if($enableWatermark)
                <div
                    x-show="enableWatermark"
                    class="mb-2.5 flex items-center justify-between gap-2 flex-wrap rounded-lg border px-3 py-2 text-xs"
                    :class="geoStatus === 'ready'
                        ? 'bg-emerald-50/70 dark:bg-emerald-950/30 border-emerald-200 dark:border-emerald-800/70 text-emerald-900 dark:text-emerald-200'
                        : (geoStatus === 'denied' || geoStatus === 'unavailable'
                            ? 'bg-amber-50/80 dark:bg-amber-950/30 border-amber-200 dark:border-amber-800/70 text-amber-900 dark:text-amber-200'
                            : 'bg-gray-50 dark:bg-gray-900/60 border-gray-200 dark:border-gray-700 text-gray-700 dark:text-gray-300')"
                >
                    <div class="flex items-start gap-2 min-w-0 flex-1">
                        <svg class="h-4 w-4 shrink-0 mt-0.5" aria-hidden="true" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 11-6 0 3 3 0 016 0z" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1115 0z" />
                        </svg>
                        <div class="min-w-0 flex-1 leading-snug">
                            <div class="font-medium text-xs break-words" x-text="getGeoPrimaryText()"></div>
                            <div
                                x-show="getGeoSecondaryText()"
                                class="font-mono text-[11px] opacity-80 truncate mt-0.5"
                                x-text="getGeoSecondaryText()"
                            ></div>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="fetchGeolocation(true)"
                        :disabled="geoStatus === 'loading'"
                        class="cursor-pointer shrink-0 rounded-md px-2 py-1 text-[11px] font-semibold border border-current/20 hover:bg-black/5 dark:hover:bg-white/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500 disabled:cursor-not-allowed disabled:opacity-60"
                        aria-label="Perbarui lokasi GPS"
                    >
                        <span x-text="geoStatus === 'loading' ? 'Mencari...' : 'Perbarui GPS'"></span>
                    </button>
                </div>
                @endif

                {{-- Alert Error jika izin kamera ditolak / tidak tersedia --}}
                <template x-if="cameraError">
                    <div class="mb-3 p-3 rounded-lg text-xs bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 text-amber-800 dark:text-amber-300 flex items-start gap-2.5">
                        <svg class="h-4 w-4 shrink-0 text-amber-600 mt-0.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" />
                        </svg>
                        <div class="flex-1">
                            <p x-text="cameraError" class="font-medium"></p>
                            <p class="text-[11px] text-amber-700 dark:text-amber-400 mt-1">
                                Pastikan kamera tidak digunakan oleh aplikasi lain dan browser memiliki izin akses kamera.
                            </p>
                        </div>
                    </div>
                </template>

                {{-- Viewport Kamera Langsung di Halaman --}}
                <div class="scp-cam-inline-viewport">
                    {{-- 1. Video Stream --}}
                    <video
                        x-ref="videoRef"
                        autoplay
                        playsinline
                        muted
                        class="scp-cam-inline-video"
                        :class="{ 'is-mirrored': currentFacingMode === 'user' }"
                        x-show="isStreaming && !isUploading"
                    ></video>

                    {{-- 2. Standby Box saat kamera belum aktif --}}
                    <div
                        x-show="!isStreaming && !isCameraLoading && !isUploading"
                        x-cloak
                        class="scp-cam-standby-box"
                    >
                        <div class="scp-cam-standby-icon">
                            <svg style="width: 22px; height: 22px;" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6.827 6.175A2.31 2.31 0 015.186 7.23c-.38.054-.757.112-1.134.175C2.999 7.58 2.25 8.507 2.25 9.574V18a2.25 2.25 0 002.25 2.25h15A2.25 2.25 0 0021.75 18V9.574c0-1.067-.75-1.994-1.802-2.169a47.865 47.865 0 00-1.134-.175 2.31 2.31 0 01-1.64-1.055l-.822-1.316a2.192 2.192 0 00-1.736-1.039 48.774 48.774 0 00-5.232 0 2.192 2.192 0 00-1.736 1.039l-.821 1.316z" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 12.75a4.5 4.5 0 11-9 0 4.5 4.5 0 019 0zM18.75 10.5h.008v.008h-.008V10.5z" />
                            </svg>
                        </div>
                        <span style="font-size: 0.8125rem; font-weight: 600; color: #f8fafc;">Kamera Belum Aktif</span>
                        <span style="font-size: 0.6875rem; color: #94a3b8; max-width: 280px; margin: 0 auto; line-height: 1.3;">
                            Klik tombol "Nyalakan Kamera" untuk mulai mengambil foto langsung.
                        </span>
                    </div>

                    {{-- 3. Indicator Loading Kamera --}}
                    <div
                        x-show="isCameraLoading"
                        x-cloak
                        class="scp-cam-loading-overlay"
                    >
                        <div class="scp-cam-spinner"></div>
                        <p class="scp-cam-loading-text">Menghubungkan Kamera...</p>
                        <p class="scp-cam-loading-subtext">Mohon izinkan akses kamera jika diminta browser</p>
                    </div>

                    {{-- 4. Indicator Menyimpan Foto --}}
                    <div
                        x-show="isUploading"
                        x-cloak
                        class="scp-cam-loading-overlay"
                    >
                        <div class="scp-cam-spinner scp-cam-spinner-success"></div>
                        <p class="scp-cam-loading-text">Menyimpan Foto Realtime...</p>
                        <p class="scp-cam-loading-subtext">Menerapkan watermark waktu & lokasi GPS</p>
                    </div>
                </div>

                {{-- Toolbar Kontrol Kamera di Bawah Video --}}
                <div class="scp-cam-inline-controls" x-show="!isDisabled">

                    {{-- A. Saat Kamera Sedang Aktif --}}
                    <template x-if="isStreaming">
                        <div class="flex items-center justify-center gap-2.5 flex-wrap w-full">
                            {{-- Tombol Ambil Foto Utama --}}
                            <button
                                type="button"
                                @click="takeSnapshot()"
                                :disabled="!isStreaming || isCameraLoading || isUploading"
                                class="scp-btn-cam-primary"
                            >
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6.827 6.175A2.31 2.31 0 015.186 7.23c-.38.054-.757.112-1.134.175C2.999 7.58 2.25 8.507 2.25 9.574V18a2.25 2.25 0 002.25 2.25h15A2.25 2.25 0 0021.75 18V9.574c0-1.067-.75-1.994-1.802-2.169a47.865 47.865 0 00-1.134-.175 2.31 2.31 0 01-1.64-1.055l-.822-1.316a2.192 2.192 0 00-1.736-1.039 48.774 48.774 0 00-5.232 0 2.192 2.192 0 00-1.736 1.039l-.821 1.316z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 12.75a4.5 4.5 0 11-9 0 4.5 4.5 0 019 0zM18.75 10.5h.008v.008h-.008V10.5z" />
                                </svg>
                                <span>Ambil Foto</span>
                            </button>

                            {{-- Tombol Putar Kamera Depan / Belakang (tampil tunggal pada perangkat mobile/dual-facing) --}}
                            <button
                                type="button"
                                x-show="canSwitchFacingMode()"
                                @click="toggleFacingMode()"
                                :disabled="isCameraLoading || isUploading || isSwitchingCamera"
                                class="scp-btn-cam-secondary cursor-pointer min-h-[44px]"
                                title="Beralih antara Kamera Depan dan Belakang"
                            >
                                <svg class="h-4 w-4 text-gray-600 dark:text-gray-300" aria-hidden="true" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99" />
                                </svg>
                                <span x-text="isSwitchingCamera ? 'Mengganti Kamera...' : (currentFacingMode === 'environment' ? 'Putar ke Kamera Depan' : 'Putar ke Kamera Belakang')"></span>
                            </button>

                            {{-- Dropdown Pilihan Perangkat (hanya untuk desktop multi-webcam tanpa mode depan/belakang) --}}
                            <div x-show="!canSwitchFacingMode() && availableDevices.length > 1">
                                <select
                                    id="scp-cam-device-{{ $getId() }}"
                                    name="scp_cam_device_{{ $getId() }}"
                                    x-model="selectedDeviceId"
                                    @change="onDeviceSelected()"
                                    :disabled="isCameraLoading || isUploading || isSwitchingCamera"
                                    aria-label="Pilih perangkat kamera"
                                    class="scp-cam-select-device cursor-pointer min-h-[44px]"
                                >
                                    <template x-for="(dev, idx) in availableDevices" :key="dev.deviceId">
                                        <option :value="dev.deviceId" x-text="dev.label || ('Kamera ' + (idx + 1))"></option>
                                    </template>
                                </select>
                            </div>

                            {{-- Tombol Matikan Kamera Sementara --}}
                            <button
                                type="button"
                                @click="stopCameraStream()"
                                class="text-xs font-semibold text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200 px-3 py-2"
                            >
                                Matikan Kamera
                            </button>
                        </div>
                    </template>

                    {{-- B. Saat Kamera Belum Aktif --}}
                    <template x-if="!isStreaming">
                        <div class="flex items-center justify-center gap-2.5 flex-wrap w-full">
                            <button
                                type="button"
                                @click="startStream()"
                                :disabled="isCameraLoading"
                                class="scp-btn-cam-primary"
                            >
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6.827 6.175A2.31 2.31 0 015.186 7.23c-.38.054-.757.112-1.134.175C2.999 7.58 2.25 8.507 2.25 9.574V18a2.25 2.25 0 002.25 2.25h15A2.25 2.25 0 0021.75 18V9.574c0-1.067-.75-1.994-1.802-2.169a47.865 47.865 0 00-1.134-.175 2.31 2.31 0 01-1.64-1.055l-.822-1.316a2.192 2.192 0 00-1.736-1.039 48.774 48.774 0 00-5.232 0 2.192 2.192 0 00-1.736 1.039l-.821 1.316z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 12.75a4.5 4.5 0 11-9 0 4.5 4.5 0 019 0zM18.75 10.5h.008v.008h-.008V10.5z" />
                                </svg>
                                <span>Nyalakan Kamera</span>
                            </button>

                            <button
                                type="button"
                                x-show="canSwitchFacingMode()"
                                @click="toggleFacingMode()"
                                :disabled="isCameraLoading || isSwitchingCamera"
                                class="scp-btn-cam-secondary cursor-pointer min-h-[44px]"
                            >
                                <svg class="h-4 w-4 text-gray-600 dark:text-gray-300" aria-hidden="true" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99" />
                                </svg>
                                <span x-text="currentFacingMode === 'environment' ? 'Mode: Kamera Belakang' : 'Mode: Kamera Depan'"></span>
                            </button>
                        </div>
                    </template>
                </div>
            </div>
            @endif
        </div>
    </div>

    <script>
        window.scpInlineCameraComponent = function(cfg) {
            return {
                statePath: cfg.statePath,
                wireInstance: cfg.wire,
                isMultiple: Boolean(cfg.isMultiple),
                maxFiles: Number(cfg.maxFiles || 1),
                items: Array.isArray(cfg.initialItems) ? cfg.initialItems.slice() : (cfg.initialValue ? [{ path: cfg.initialValue, url: cfg.initialUrl, isPdf: false, revealed: false, timestamp: null, locationLabel: null }] : []),
                activeIndex: 0,
                isAddingMore: false,
                replacingIndex: null,
                photoValue: cfg.initialValue,
                itemUrl: cfg.initialUrl,
                uploadUrl: cfg.uploadUrl,
                reverseGeocodeUrl: cfg.reverseGeocodeUrl,
                csrfToken: cfg.csrfToken,
                directory: cfg.directory,
                maxSizeKb: cfg.maxSizeKb,
                enableWatermark: Boolean(cfg.enableWatermark),
                defaultFacingMode: cfg.defaultFacingMode || 'environment',
                captureType: cfg.captureType,
                isDisabled: Boolean(cfg.isDisabled),

                hasItem: Boolean((Array.isArray(cfg.initialItems) && cfg.initialItems.length > 0) || cfg.initialValue),
                isPhotoRevealed: false,
                isPhotoLoading: false,
                photoLoadError: false,
                isStreaming: false,
                isCameraLoading: false,
                isUploading: false,
                cameraError: null,
                capturedTimestamp: null,
                capturedLocationLabel: null,

                geoStatus: 'idle',
                geoLat: null,
                geoLng: null,
                geoAccuracy: null,
                geoAddress: null,
                geoAddressLoading: false,
                geoError: null,
                _geoWatchId: null,
                _geoPromise: null,
                _isDestroyed: false,
                _boundCleanup: null,
                _disconnectObserver: null,

                mediaStream: null,
                currentFacingMode: cfg.defaultFacingMode || 'environment',
                availableDevices: [],
                selectedDeviceId: null,
                isSwitchingCamera: false,

                initComponent() {
                    this._isDestroyed = false;
                    this._boundCleanup = () => {
                        this.stopCameraStream();
                        this.stopGeoWatch();
                    };
                    window.addEventListener('beforeunload', this._boundCleanup);
                    window.addEventListener('pagehide', this._boundCleanup);

                    // Stop camera if this element is detached from DOM by Livewire morphing
                    if (typeof MutationObserver !== 'undefined' && this.$el) {
                        this._disconnectObserver = new MutationObserver(() => {
                            if (this.$el && !this.$el.isConnected) {
                                this.destroy();
                            }
                        });
                        this._disconnectObserver.observe(document.body, {
                            childList: true,
                            subtree: true,
                        });
                    }

                    // Start stream using defaultFacingMode first so mobile opens the requested lens before enumerating devices.
                    if (!this.hasItem && !this.isDisabled) {
                        this.$nextTick(() => {
                            if (this._isDestroyed || (this.$el && !this.$el.isConnected)) return;
                            if (this.enableWatermark) {
                                this.fetchGeolocation(false);
                            }
                            this.startStream({
                                preferredFacing: this.currentFacingMode,
                                allowGenericFallback: true,
                            });
                        });
                    }
                },

                destroy() {
                    if (this._isDestroyed) return;
                    this._isDestroyed = true;
                    this.stopCameraStream();
                    this.stopGeoWatch();
                    if (this._boundCleanup) {
                        window.removeEventListener('beforeunload', this._boundCleanup);
                        window.removeEventListener('pagehide', this._boundCleanup);
                        this._boundCleanup = null;
                    }
                    if (this._disconnectObserver) {
                        this._disconnectObserver.disconnect();
                        this._disconnectObserver = null;
                    }
                },

                stopGeoWatch() {
                    if (this._geoWatchId !== null && navigator.geolocation) {
                        try { navigator.geolocation.clearWatch(this._geoWatchId); } catch (e) {}
                        this._geoWatchId = null;
                    }
                },

                selectItem(index) {
                    if (index < 0 || index >= this.items.length) return;
                    this.activeIndex = index;
                    const active = this.items[index];
                    this.photoValue = active.path;
                    this.itemUrl = active.url;
                    this.isPhotoRevealed = Boolean(active.revealed);
                    this.isPhotoLoading = false;
                    this.photoLoadError = false;
                    this.capturedTimestamp = active.timestamp || null;
                    this.capturedLocationLabel = active.locationLabel || null;
                },

                toggleItemPreview(index) {
                    if (index < 0 || index >= this.items.length) return;
                    const item = this.items[index];
                    if (item.isPdf && item.url) {
                        window.open(item.url, '_blank', 'noopener');
                        return;
                    }
                    if (this.activeIndex === index && this.isPhotoRevealed) {
                        this.hideSavedPhoto();
                        return;
                    }
                    this.activeIndex = index;
                    this.photoValue = item.path;
                    this.itemUrl = item.url;
                    this.capturedTimestamp = item.timestamp || null;
                    this.capturedLocationLabel = item.locationLabel || null;
                    this.revealSavedPhoto();
                },

                startAddingPhoto() {
                    if (this.isDisabled || !this.isMultiple || this.items.length >= this.maxFiles) return;
                    this.replacingIndex = null;
                    this.isAddingMore = true;
                    this.cameraError = null;
                    if (this.enableWatermark) {
                        this.fetchGeolocation(false);
                    }
                    this.$nextTick(() => {
                        this.startStream({
                            preferredFacing: this.currentFacingMode,
                            allowGenericFallback: true,
                        });
                    });
                },

                cancelAddingPhoto() {
                    this.stopCameraStream();
                    this.isAddingMore = false;
                    this.replacingIndex = null;
                },

                removeItemAt(index) {
                    if (this.isDisabled || index < 0 || index >= this.items.length) return;
                    if (!confirm('Hapus foto ini dari daftar bukti?')) return;
                    this.items.splice(index, 1);
                    if (this.items.length === 0) {
                        this.resetCaptureAndRestartCamera();
                        return;
                    }
                    const nextIdx = Math.min(this.activeIndex, this.items.length - 1);
                    this.selectItem(nextIdx);
                    this.syncLivewire(this.isMultiple ? this.items.map(i => i.path) : this.items[0].path);
                },

                revealSavedPhoto() {
                    if (!this.itemUrl) return;
                    this.photoLoadError = false;
                    this.isPhotoLoading = true;
                    this.isPhotoRevealed = true;
                    if (this.items[this.activeIndex]) {
                        this.items[this.activeIndex].revealed = true;
                    }
                },

                hideSavedPhoto() {
                    this.isPhotoRevealed = false;
                    this.isPhotoLoading = false;
                    this.photoLoadError = false;
                    if (this.items[this.activeIndex]) {
                        this.items[this.activeIndex].revealed = false;
                    }
                },

                toggleSavedPhoto() {
                    if (this.isPhotoRevealed) {
                        this.hideSavedPhoto();
                    } else {
                        this.revealSavedPhoto();
                    }
                },

                getGeoPrimaryText() {
                    if (this.geoStatus === 'loading') {
                        return 'Mengambil lokasi GPS...';
                    }
                    if (this.geoStatus === 'ready' && this.geoLat !== null && this.geoLng !== null) {
                        if (this.geoAddress) {
                            return `Lokasi: ${this.geoAddress}`;
                        }
                        if (this.geoAddressLoading) {
                            return 'Mencari keterangan alamat lokasi...';
                        }
                        return 'Koordinat GPS terdeteksi';
                    }
                    if (this.geoStatus === 'denied') {
                        return this.geoError || 'Izin lokasi ditolak. Aktifkan izin lokasi di browser agar keterangan lokasi tercatat.';
                    }
                    if (this.geoStatus === 'unavailable') {
                        return this.geoError || 'Lokasi GPS belum tersedia pada perangkat ini.';
                    }
                    return 'Menunggu koordinat GPS...';
                },

                getGeoSecondaryText() {
                    if (this.geoStatus === 'ready' && this.geoLat !== null && this.geoLng !== null) {
                        return this.formatWatermarkLocation();
                    }
                    return null;
                },

                formatWatermarkLocation() {
                    if (this.geoLat === null || this.geoLng === null) {
                        return null;
                    }
                    const coords = `${this.geoLat.toFixed(6)}, ${this.geoLng.toFixed(6)}`;
                    const acc = this.geoAccuracy ? ` (±${Math.round(this.geoAccuracy)}m)` : '';
                    return `Koordinat: ${coords}${acc}`;
                },

                fetchGeolocation(forceRefresh = false) {
                    if (!navigator.geolocation) {
                        this.geoStatus = 'unavailable';
                        this.geoError = 'Browser ini tidak mendukung fitur Geolocation.';
                        return Promise.resolve(false);
                    }

                    if (!forceRefresh && this.geoStatus === 'ready' && this.geoLat !== null && this.geoLng !== null) {
                        return Promise.resolve(true);
                    }

                    if (!forceRefresh && this.geoStatus === 'loading' && this._geoPromise) {
                        return this._geoPromise;
                    }

                    this.stopGeoWatch();
                    this.geoStatus = 'loading';
                    this.geoError = null;
                    if (forceRefresh) {
                        this.geoAddress = null;
                    }

                    this._geoPromise = new Promise((resolve) => {
                        let bestPos = null;
                        let finished = false;

                        const finalize = () => {
                            if (finished) return;
                            finished = true;
                            this.stopGeoWatch();
                            this._geoPromise = null;
                            if (bestPos) {
                                this.geoLat = Number(bestPos.coords.latitude);
                                this.geoLng = Number(bestPos.coords.longitude);
                                this.geoAccuracy = bestPos.coords.accuracy ? Number(bestPos.coords.accuracy) : null;
                                this.geoStatus = 'ready';
                                this.geoError = null;
                                this.resolveReverseGeocode(this.geoLat, this.geoLng, this.geoAccuracy);
                                resolve(true);
                            } else {
                                this.geoStatus = 'unavailable';
                                this.geoError = 'Waktu pencarian GPS habis. Klik Perbarui GPS untuk mencoba lagi.';
                                resolve(false);
                            }
                        };

                        const maxSampleMs = forceRefresh ? 5000 : 3500;
                        const timer = setTimeout(finalize, maxSampleMs);

                        this._geoWatchId = navigator.geolocation.watchPosition(
                            (position) => {
                                const acc = position.coords.accuracy ? Number(position.coords.accuracy) : Infinity;
                                const bestAcc = bestPos && bestPos.coords.accuracy ? Number(bestPos.coords.accuracy) : Infinity;
                                if (!bestPos || acc < bestAcc) {
                                    bestPos = position;
                                }
                                if (acc <= 25) {
                                    clearTimeout(timer);
                                    finalize();
                                }
                            },
                            (err) => {
                                clearTimeout(timer);
                                this.stopGeoWatch();
                                if (bestPos) {
                                    finalize();
                                    return;
                                }
                                finished = true;
                                this._geoPromise = null;
                                if (err && err.code === 1) {
                                    this.geoStatus = 'denied';
                                    this.geoError = 'Izin lokasi ditolak. Foto tetap dapat diambil tanpa koordinat GPS.';
                                } else if (err && err.code === 3) {
                                    this.geoStatus = 'unavailable';
                                    this.geoError = 'Waktu pencarian GPS habis. Klik Perbarui GPS untuk mencoba lagi.';
                                } else {
                                    this.geoStatus = 'unavailable';
                                    this.geoError = 'Lokasi GPS tidak tersedia saat ini.';
                                }
                                resolve(false);
                            },
                            {
                                enableHighAccuracy: true,
                                timeout: forceRefresh ? 10000 : 6000,
                                maximumAge: 0,
                            }
                        );
                    });

                    return this._geoPromise;
                },

                async resolveReverseGeocode(lat, lng, accuracy = null) {
                    if (!this.reverseGeocodeUrl) return null;
                    this.geoAddressLoading = true;
                    try {
                        const controller = new AbortController();
                        const timer = setTimeout(() => controller.abort(), 4500);
                        const sep = this.reverseGeocodeUrl.includes('?') ? '&' : '?';
                        const accParam = accuracy !== null && !Number.isNaN(Number(accuracy))
                            ? `&accuracy=${encodeURIComponent(Number(accuracy))}`
                            : '';
                        const url = `${this.reverseGeocodeUrl}${sep}lat=${encodeURIComponent(lat)}&lng=${encodeURIComponent(lng)}${accParam}`;
                        const resp = await fetch(url, {
                            headers: { 'Accept': 'application/json' },
                            signal: controller.signal,
                        });
                        clearTimeout(timer);
                        if (!resp.ok) return null;
                        const data = await resp.json();
                        if (data && data.address) {
                            this.geoAddress = data.address;
                            return this.geoAddress;
                        }
                        return null;
                    } catch (e) {
                        // Offline atau dibatasi jaringan: tetap gunakan koordinat GPS
                        return null;
                    } finally {
                        this.geoAddressLoading = false;
                    }
                },

                // Contract alias for testing compatibility
                closeCameraModal() {
                    this.stopCameraStream();
                },

                inferFacingFromLabel(label) {
                    const text = String(label || '').toLowerCase();
                    if (!text) return null;
                    if (/\b(front|user|selfie|facetime|depan)\b/.test(text)) {
                        return 'user';
                    }
                    if (/\b(back|rear|environment|belakang)\b/.test(text)) {
                        return 'environment';
                    }
                    return null;
                },

                isMobileDevice() {
                    const ua = navigator.userAgent || '';
                    return /Android|iPhone|iPad|iPod|Mobile/i.test(ua) ||
                        (navigator.maxTouchPoints > 1 && window.matchMedia && window.matchMedia('(pointer: coarse)').matches);
                },

                canSwitchFacingMode() {
                    if (this.availableDevices.length <= 1) {
                        return false;
                    }
                    const hasFront = this.availableDevices.some((d) => this.inferFacingFromLabel(d.label) === 'user');
                    const hasBack = this.availableDevices.some((d) => this.inferFacingFromLabel(d.label) === 'environment');
                    if (hasFront && hasBack) {
                        return true;
                    }
                    return this.isMobileDevice();
                },

                findDeviceForFacing(targetFacing, excludeDeviceId = null) {
                    if (!this.availableDevices.length) return null;

                    const matching = this.availableDevices.filter(
                        (d) => this.inferFacingFromLabel(d.label) === targetFacing
                    );

                    if (matching.length > 0) {
                        // Prefer the primary sensor over auxiliary wide/macro/tele/depth lenses.
                        const primary = matching.find(
                            (d) => !/\b(wide|ultra|macro|tele|depth|ir|bokeh|mono)\b/i.test(d.label || '')
                        );
                        return primary || matching[0];
                    }

                    // Fallback when browser hides labels on a 2-camera mobile device.
                    if (this.availableDevices.length === 2 && excludeDeviceId) {
                        return this.availableDevices.find((d) => d.deviceId !== excludeDeviceId) || null;
                    }

                    return null;
                },

                syncActiveTrackState(stream, fallbackFacing = null) {
                    const track = stream && typeof stream.getVideoTracks === 'function'
                        ? stream.getVideoTracks()[0]
                        : null;
                    const settings = track && typeof track.getSettings === 'function'
                        ? track.getSettings()
                        : {};

                    if (settings.deviceId) {
                        this.selectedDeviceId = settings.deviceId;
                    }

                    const settingsFacing = settings.facingMode === 'user' || settings.facingMode === 'environment'
                        ? settings.facingMode
                        : null;
                    const trackLabelFacing = this.inferFacingFromLabel(track ? track.label : '');
                    const matchedDev = settings.deviceId
                        ? this.availableDevices.find((d) => d.deviceId === settings.deviceId)
                        : null;
                    const deviceLabelFacing = matchedDev ? this.inferFacingFromLabel(matchedDev.label) : null;

                    this.currentFacingMode = settingsFacing || trackLabelFacing || deviceLabelFacing || fallbackFacing || this.defaultFacingMode;
                },

                async loadAvailableDevices() {
                    try {
                        if (!navigator.mediaDevices || !navigator.mediaDevices.enumerateDevices) {
                            return;
                        }
                        const devices = await navigator.mediaDevices.enumerateDevices();
                        this.availableDevices = devices.filter((d) => d.kind === 'videoinput');
                        if (this.mediaStream) {
                            this.syncActiveTrackState(this.mediaStream, this.currentFacingMode);
                        }
                    } catch (e) {
                        console.warn('Gagal mendeteksi daftar kamera:', e);
                    }
                },

                async startStream(options = {}) {
                    if (this.isDisabled || this.isSwitchingCamera) return false;

                    const preferredFacing = options.preferredFacing || this.currentFacingMode || this.defaultFacingMode;
                    const preferredDeviceId = options.preferredDeviceId ?? null;
                    const allowGenericFallback = options.allowGenericFallback !== false;
                    const avoidDeviceId = options.avoidDeviceId || null;

                    const hadActiveStream = Boolean(this.mediaStream);
                    this.isSwitchingCamera = true;
                    this.isCameraLoading = true;
                    this.cameraError = null;
                    this.stopCameraStream();

                    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                        this.cameraError = 'Browser ini tidak mendukung akses kamera perangkat secara langsung.';
                        this.isCameraLoading = false;
                        this.isSwitchingCamera = false;
                        return false;
                    }

                    try {
                        // Give mobile camera hardware time to release the previous sensor before opening another lens.
                        if (hadActiveStream) {
                            await new Promise((resolve) => setTimeout(resolve, 160));
                        }

                        const attempts = [];
                        if (preferredDeviceId) {
                            attempts.push({
                                video: {
                                    deviceId: { exact: preferredDeviceId },
                                    width: { ideal: 1280 },
                                    height: { ideal: 720 },
                                },
                                audio: false,
                            });
                            attempts.push({
                                video: { deviceId: { exact: preferredDeviceId } },
                                audio: false,
                            });
                        } else {
                            const matchedDevice = this.findDeviceForFacing(preferredFacing, avoidDeviceId);
                            attempts.push({
                                video: {
                                    facingMode: { exact: preferredFacing },
                                    width: { ideal: 1280 },
                                    height: { ideal: 720 },
                                },
                                audio: false,
                            });
                            if (matchedDevice && matchedDevice.deviceId) {
                                attempts.push({
                                    video: {
                                        deviceId: { exact: matchedDevice.deviceId },
                                        width: { ideal: 1280 },
                                        height: { ideal: 720 },
                                    },
                                    audio: false,
                                });
                            }
                            attempts.push({
                                video: { facingMode: { exact: preferredFacing } },
                                audio: false,
                            });
                            if (matchedDevice && matchedDevice.deviceId) {
                                attempts.push({
                                    video: { deviceId: { exact: matchedDevice.deviceId } },
                                    audio: false,
                                });
                            }
                            if (allowGenericFallback) {
                                attempts.push({
                                    video: {
                                        facingMode: { ideal: preferredFacing },
                                        width: { ideal: 1280 },
                                        height: { ideal: 720 },
                                    },
                                    audio: false,
                                });
                                attempts.push({ video: true, audio: false });
                            }
                        }

                        let stream = null;
                        let lastErr = null;
                        for (let i = 0; i < attempts.length; i++) {
                            try {
                                const candidate = await navigator.mediaDevices.getUserMedia(attempts[i]);
                                const track = candidate.getVideoTracks()[0];
                                const activeId = track && typeof track.getSettings === 'function'
                                    ? track.getSettings().deviceId
                                    : null;

                                // If switching cameras and the browser returned the exact same lens, try the next strategy.
                                if (avoidDeviceId && activeId && activeId === avoidDeviceId && i < attempts.length - 1) {
                                    candidate.getTracks().forEach((t) => {
                                        try { t.stop(); } catch (e) {}
                                    });
                                    continue;
                                }

                                stream = candidate;
                                break;
                            } catch (attemptErr) {
                                lastErr = attemptErr;
                            }
                        }

                        if (!stream) {
                            throw lastErr || new Error('Perangkat kamera tujuan tidak tersedia.');
                        }

                        if (this._isDestroyed || (this.$el && !this.$el.isConnected)) {
                            stream.getTracks().forEach(track => {
                                try { track.stop(); } catch (e) {}
                            });
                            return false;
                        }

                        this.mediaStream = stream;
                        this.syncActiveTrackState(stream, preferredFacing);
                        this.isStreaming = true;
                        this.isCameraLoading = false;

                        this.$nextTick(() => {
                            if (this.$refs.videoRef) {
                                this.$refs.videoRef.srcObject = stream;
                                this.$refs.videoRef.play().catch((e) => console.warn('Video play error:', e));
                            }
                        });

                        await this.loadAvailableDevices();
                        return true;
                    } catch (err) {
                        console.warn('Kamera gagal dimulai:', err);
                        this.isCameraLoading = false;
                        this.isStreaming = false;
                        this.stopCameraStream();

                        if (err.name === 'NotAllowedError' || err.name === 'PermissionDeniedError') {
                            this.cameraError = 'Izin kamera ditolak. Silakan izinkan akses kamera di ikon gembok pada address bar browser Anda.';
                        } else if (err.name === 'NotReadableError' || (err.message && err.message.toLowerCase().includes('could not start video source'))) {
                            this.cameraError = 'Kamera sedang digunakan oleh aplikasi lain atau driver sibuk. Tutup aplikasi tersebut lalu coba lagi.';
                        } else if (err.name === 'NotFoundError' || err.name === 'DevicesNotFoundError') {
                            this.cameraError = 'Tidak ada perangkat kamera yang terdeteksi pada perangkat ini.';
                        } else {
                            this.cameraError = 'Kendala akses kamera: ' + (err.message || err.name);
                        }
                        return false;
                    } finally {
                        this.isSwitchingCamera = false;
                    }
                },

                stopCameraStream() {
                    if (this.mediaStream) {
                        this.mediaStream.getTracks().forEach(track => {
                            try { track.stop(); } catch (e) {}
                        });
                        this.mediaStream = null;
                    }
                    if (this.$refs.videoRef) {
                        this.$refs.videoRef.srcObject = null;
                    }
                    this.isStreaming = false;
                },

                async switchFacingMode(mode) {
                    if (this.isSwitchingCamera || this.currentFacingMode === mode) return;

                    if (!this.isStreaming) {
                        this.currentFacingMode = mode;
                        this.selectedDeviceId = null;
                        return;
                    }

                    const previousFacing = this.currentFacingMode;
                    const previousDeviceId = this.selectedDeviceId;

                    const switched = await this.startStream({
                        preferredFacing: mode,
                        avoidDeviceId: previousDeviceId,
                        allowGenericFallback: false,
                    });

                    // Restore the previous lens cleanly instead of mirroring the same camera on failure.
                    if (!switched) {
                        this.cameraError = null;
                        await this.startStream({
                            preferredFacing: previousFacing,
                            preferredDeviceId: previousDeviceId,
                            allowGenericFallback: true,
                        });
                    }
                },

                async toggleFacingMode() {
                    const nextMode = this.currentFacingMode === 'user' ? 'environment' : 'user';
                    await this.switchFacingMode(nextMode);
                },

                async onDeviceSelected() {
                    if (!this.selectedDeviceId) return;
                    await this.startStream({
                        preferredDeviceId: this.selectedDeviceId,
                        allowGenericFallback: true,
                    });
                },

                async takeSnapshot() {
                    if (!this.mediaStream || !this.$refs.videoRef) return;
                    const video = this.$refs.videoRef;
                    const canvas = this.$refs.snapshotCanvasRef;

                    if (!video.videoWidth || !video.videoHeight) {
                        alert('Kamera sedang memuat, silakan tunggu sejenak lalu tekan kembali.');
                        return;
                    }

                    if (this.enableWatermark && this.geoLat === null && this.geoStatus !== 'denied') {
                        await Promise.race([
                            this.fetchGeolocation(false),
                            new Promise((resolve) => setTimeout(resolve, 2500)),
                        ]);
                    }

                    if (this.enableWatermark && this.geoLat !== null && !this.geoAddress) {
                        await Promise.race([
                            this.resolveReverseGeocode(this.geoLat, this.geoLng, this.geoAccuracy),
                            new Promise((resolve) => setTimeout(resolve, 2500)),
                        ]);
                    }

                    canvas.width = video.videoWidth;
                    canvas.height = video.videoHeight;
                    const ctx = canvas.getContext('2d');

                    ctx.save();
                    if (this.currentFacingMode === 'user') {
                        ctx.translate(canvas.width, 0);
                        ctx.scale(-1, 1);
                    }
                    ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
                    ctx.restore();

                    if (this.enableWatermark) {
                        this.applyWatermark(ctx, canvas.width, canvas.height);
                    }

                    const dataUrl = canvas.toDataURL('image/jpeg', 0.88);

                    // Hentikan video stream setelah foto diambil
                    this.stopCameraStream();

                    // Simpan ke backend via upload endpoint
                    await this.uploadCapturedPhoto(dataUrl);
                },

                wrapCanvasText(ctx, text, maxWidth, maxLines = 2) {
                    const words = String(text || '').trim().split(/\s+/).filter(Boolean);
                    if (words.length === 0) return [];

                    const lines = [];
                    let current = words[0];

                    for (let i = 1; i < words.length; i++) {
                        const test = `${current} ${words[i]}`;
                        if (ctx.measureText(test).width <= maxWidth || lines.length >= maxLines - 1) {
                            current = test;
                        } else {
                            lines.push(current);
                            current = words[i];
                        }
                    }

                    if (current) {
                        lines.push(current);
                    }

                    return lines.slice(0, maxLines);
                },

                applyWatermark(ctx, width, height) {
                    const now = new Date();
                    const dateStr = now.toLocaleDateString('id-ID', {
                        day: '2-digit', month: 'short', year: 'numeric'
                    }) + ' ' + now.toLocaleTimeString('id-ID', {
                        hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false
                    }) + ' WIB';

                    const baseFont = Math.max(12, Math.round(height * 0.024));
                    const subFont = Math.max(10, Math.round(baseFont * 0.84));
                    const lineHeight = Math.round(baseFont * 1.32);
                    const padY = Math.max(10, Math.round(baseFont * 0.7));
                    const padX = Math.max(14, Math.round(width * 0.018));
                    const maxTextWidth = Math.max(120, width - (padX * 2));

                    const coordsLine = this.formatWatermarkLocation() || 'GPS: Lokasi tidak tersedia';
                    ctx.font = '500 ' + subFont + 'px sans-serif';
                    const addressLines = this.geoAddress
                        ? this.wrapCanvasText(ctx, `Lokasi: ${this.geoAddress}`, maxTextWidth, 2)
                        : [];

                    const lineCount = 3 + addressLines.length;
                    const barHeight = (padY * 2) + (lineHeight * lineCount);
                    const y = height - barHeight;

                    ctx.fillStyle = 'rgba(15, 23, 42, 0.84)';
                    ctx.fillRect(0, y, width, barHeight);

                    ctx.fillStyle = '#10b981';
                    ctx.fillRect(0, y, width, 3);

                    let cursorY = y + padY + baseFont;

                    ctx.font = 'bold ' + baseFont + 'px sans-serif';
                    ctx.fillStyle = '#ffffff';
                    ctx.fillText('SCP SMK - BUKTI REALTIME', padX, cursorY, maxTextWidth);

                    cursorY += lineHeight;
                    ctx.font = '600 ' + subFont + 'px monospace';
                    ctx.fillStyle = '#34d399';
                    ctx.fillText(dateStr, padX, cursorY, maxTextWidth);

                    for (const addrLine of addressLines) {
                        cursorY += lineHeight;
                        ctx.font = '500 ' + subFont + 'px sans-serif';
                        ctx.fillStyle = '#f8fafc';
                        ctx.fillText(addrLine, padX, cursorY, maxTextWidth);
                    }

                    cursorY += lineHeight;
                    ctx.font = '500 ' + subFont + 'px monospace';
                    ctx.fillStyle = this.geoLat !== null ? '#cbd5e1' : '#fcd34d';
                    ctx.fillText(coordsLine, padX, cursorY, maxTextWidth);
                },

                async uploadCapturedPhoto(dataUrl) {
                    this.isUploading = true;
                    try {
                        const locationLabel = this.geoAddress
                            ? `${this.formatWatermarkLocation() || ''} | ${this.geoAddress}`.replace(/^\s*\|\s*/, '')
                            : this.formatWatermarkLocation();

                        const response = await fetch(this.uploadUrl, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': this.csrfToken,
                            },
                            body: JSON.stringify({
                                photo_base64: dataUrl,
                                folder: this.directory,
                                latitude: this.geoLat,
                                longitude: this.geoLng,
                                accuracy: this.geoAccuracy,
                                location_label: locationLabel,
                            })
                        });

                        const result = await response.json();
                        if (result.success) {
                            const now = new Date();
                            const ts = now.toLocaleDateString('id-ID', {
                                day: '2-digit', month: 'short', year: 'numeric'
                            }) + ' ' + now.toLocaleTimeString('id-ID');

                            const newItem = {
                                path: result.path,
                                url: result.url,
                                filename: result.filename || (result.path ? String(result.path).split('/').pop() : 'foto.jpg'),
                                sizeFormatted: result.size_formatted || null,
                                isPdf: false,
                                revealed: false,
                                timestamp: ts,
                                locationLabel: locationLabel,
                            };

                            if (this.isMultiple) {
                                if (this.replacingIndex !== null && this.replacingIndex >= 0 && this.replacingIndex < this.items.length) {
                                    this.items.splice(this.replacingIndex, 1, newItem);
                                    this.activeIndex = this.replacingIndex;
                                } else if (this.items.length < this.maxFiles) {
                                    this.items.push(newItem);
                                    this.activeIndex = this.items.length - 1;
                                }
                                this.replacingIndex = null;
                                this.isAddingMore = false;
                                this.hasItem = this.items.length > 0;
                                this.selectItem(this.activeIndex);
                                await this.syncLivewire(this.items.map(i => i.path));
                            } else {
                                newItem.revealed = true;
                                this.items = [newItem];
                                this.activeIndex = 0;
                                this.photoValue = result.path;
                                this.itemUrl = result.url;
                                this.hasItem = true;
                                this.isPhotoRevealed = true;
                                this.isPhotoLoading = false;
                                this.photoLoadError = false;
                                this.capturedTimestamp = ts;
                                this.capturedLocationLabel = locationLabel;
                                await this.syncLivewire(result.path);
                            }
                        } else {
                            this.isUploading = false;
                            alert('Gagal menyimpan foto: ' + (result.message || 'Terjadi kesalahan'));
                            // Jika gagal, nyalakan kembali stream kamera setelah DOM siap
                            this.$nextTick(() => {
                                this.startStream({
                                    preferredFacing: this.currentFacingMode,
                                    allowGenericFallback: true,
                                });
                            });
                        }
                    } catch (e) {
                        console.error('Upload camera snapshot gagal:', e);
                        this.isUploading = false;
                        alert('Gagal mengunggah foto: ' + e.message);
                        this.$nextTick(() => {
                            this.startStream({
                                preferredFacing: this.currentFacingMode,
                                allowGenericFallback: true,
                            });
                        });
                    } finally {
                        this.isUploading = false;
                    }
                },

                resetCaptureAndRestartCamera() {
                    this.stopCameraStream();
                    this.items = [];
                    this.activeIndex = 0;
                    this.isAddingMore = false;
                    this.replacingIndex = null;
                    this.photoValue = null;
                    this.itemUrl = null;
                    this.hasItem = false;
                    this.isPhotoRevealed = false;
                    this.isPhotoLoading = false;
                    this.photoLoadError = false;
                    this.isUploading = false;
                    this.isCameraLoading = false;
                    this.isSwitchingCamera = false;
                    this.cameraError = null;
                    this.selectedDeviceId = null;
                    this.capturedTimestamp = null;
                    this.capturedLocationLabel = null;
                    this.syncLivewire(this.isMultiple ? [] : null);
                    if (this.enableWatermark) {
                        this.fetchGeolocation(false);
                    }
                    this.$nextTick(() => {
                        this.startStream({
                            preferredFacing: this.currentFacingMode,
                            allowGenericFallback: true,
                        });
                    });
                },

                async retakePhoto() {
                    if (this.isDisabled) return;
                    if (this.isMultiple && this.items.length > 0) {
                        this.replacingIndex = this.activeIndex;
                        this.isAddingMore = true;
                        this.cameraError = null;
                        if (this.enableWatermark) {
                            this.fetchGeolocation(false);
                        }
                        this.$nextTick(() => {
                            this.startStream({
                                preferredFacing: this.currentFacingMode,
                                allowGenericFallback: true,
                            });
                        });
                        return;
                    }
                    this.resetCaptureAndRestartCamera();
                },

                removeItem() {
                    if (this.isDisabled) return;
                    if (this.isMultiple && this.items.length > 1) {
                        this.removeItemAt(this.activeIndex);
                        return;
                    }
                    if (confirm('Apakah Anda yakin ingin menghapus foto bukti ini dan mengambil foto baru?')) {
                        this.resetCaptureAndRestartCamera();
                    }
                },

                async syncLivewire(value) {
                    const payload = Array.isArray(value) ? value.map((v) => String(v)) : value;
                    this.photoValue = Array.isArray(payload) ? (payload[this.activeIndex] || payload[0] || null) : payload;
                    const wire = this.wireInstance || (typeof this.$wire !== 'undefined' ? this.$wire : null) || (window.Livewire && this.$el ? window.Livewire.find(this.$el.closest('[wire\\:id]')?.getAttribute('wire:id')) : null);
                    if (wire) {
                        if (typeof wire.set === 'function') {
                            return await wire.set(this.statePath, payload);
                        } else if (typeof wire.$set === 'function') {
                            return await wire.$set(this.statePath, payload);
                        }
                    }
                }
            };
        };
    </script>
</x-filament-forms::field-wrapper>
