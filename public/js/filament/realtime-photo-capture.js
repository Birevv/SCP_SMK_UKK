/**
 * Realtime Photo Capture Component for Filament Forms
 * Supports inline video streaming, snapshot capture, watermarking, retake, and preview.
 */
function scpInlineCameraComponent(cfg) {
    return {
        statePath: cfg.statePath,
        wireInstance: cfg.wire,
        isMultiple: Boolean(cfg.isMultiple),
        maxFiles: Number(cfg.maxFiles || 1),
        items: Array.isArray(cfg.initialItems)
            ? cfg.initialItems.slice()
            : (cfg.initialValue
                ? [{
                    path: cfg.initialValue,
                    url: cfg.initialUrl,
                    filename: String(cfg.initialValue).split('/').pop(),
                    sizeFormatted: null,
                    isPdf: false,
                    revealed: false,
                    timestamp: null,
                    locationLabel: null,
                }]
                : []),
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

        mediaStream: null,
        currentFacingMode: cfg.defaultFacingMode || 'environment',
        availableDevices: [],
        selectedDeviceId: null,
        isSwitchingCamera: false,

        initComponent() {
            window.addEventListener('beforeunload', () => {
                this.stopCameraStream();
                this.stopGeoWatch();
            });
            window.addEventListener('pagehide', () => {
                this.stopCameraStream();
                this.stopGeoWatch();
            });

            // Start stream using defaultFacingMode first so mobile opens the requested lens before enumerating devices.
            if (!this.hasItem && !this.isDisabled) {
                this.$nextTick(() => {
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
                        // Berhenti lebih cepat jika akurasi GPS sudah sangat presisi (<= 25m)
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
                const primary = matching.find(
                    (d) => !/\b(wide|ultra|macro|tele|depth|ir|bokeh|mono)\b/i.test(d.label || '')
                );
                return primary || matching[0];
            }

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
                    alert('Gagal menyimpan foto: ' + (result.message || 'Terjadi kesalahan'));
                    this.startStream();
                }
            } catch (e) {
                console.error('Upload camera snapshot gagal:', e);
                alert('Gagal mengunggah foto: ' + e.message);
                this.startStream();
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
}

window.scpInlineCameraComponent = scpInlineCameraComponent;

