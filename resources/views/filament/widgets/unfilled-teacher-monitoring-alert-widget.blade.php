<x-filament-widgets::widget>
    @if (! empty($pendingDudis))
        <style>
            .pkl-mon-alert {
                display: flex;
                align-items: center;
                justify-content: space-between;
                flex-wrap: wrap;
                gap: 16px;
                padding: 16px 20px;
                border-radius: 12px;
                background: #fffbeb;
                border: 1px solid #f59e0b;
                color: #78350f;
            }
            .dark .pkl-mon-alert {
                background: rgba(120, 53, 15, 0.28);
                border-color: rgba(245, 158, 11, 0.45);
                color: #fef3c7;
            }
            .pkl-mon-alert-title {
                margin: 0;
                font-size: 0.9375rem;
                font-weight: 700;
                color: #78350f;
            }
            .dark .pkl-mon-alert-title {
                color: #fde68a;
            }
            .pkl-mon-alert-body {
                margin: 4px 0 0;
                font-size: 0.875rem;
                color: #92400e;
            }
            .dark .pkl-mon-alert-body {
                color: #fef3c7;
            }
            .pkl-mon-alert-btn {
                display: inline-flex;
                align-items: center;
                gap: 6px;
                padding: 10px 16px;
                min-height: 44px;
                border-radius: 8px;
                background: #1e3a8a;
                color: #ffffff;
                font-size: 0.875rem;
                font-weight: 600;
                text-decoration: none;
                cursor: pointer;
                white-space: nowrap;
            }
            .pkl-mon-alert-btn:hover {
                background: #172554;
            }
            .pkl-mon-alert-btn:focus-visible {
                outline: 2px solid #1e3a8a;
                outline-offset: 2px;
            }
        </style>

        <div class="pkl-mon-alert" role="region" aria-label="Pengingat Monitoring PKL Awal Bulan">
            <div>
                <p class="pkl-mon-alert-title">Pengingat Monitoring PKL Bulan {{ $monthLabel }}</p>
                <p class="pkl-mon-alert-body">
                    Anda memiliki {{ count($pendingDudis) }} DUDI bimbingan yang belum diisi Jurnal Guru PKL bulan ini:
                    <strong>{{ collect($pendingDudis)->pluck('name')->take(3)->implode(', ') }}@if(count($pendingDudis) > 3) dan {{ count($pendingDudis) - 3 }} lainnya @endif</strong>.
                </p>
            </div>

            <a href="{{ $createUrl }}" class="pkl-mon-alert-btn">
                Isi Jurnal Guru PKL
            </a>
        </div>
    @endif
</x-filament-widgets::widget>
