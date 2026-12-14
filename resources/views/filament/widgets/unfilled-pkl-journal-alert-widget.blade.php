<x-filament-widgets::widget>
    <div wire:poll.15s>
    @if (! empty($pklWindow['is_active']) && ! empty($pklWindow['pending_dates']))
        <div class="scp-alert-container">
            <div class="scp-alert-header">
                <div class="scp-alert-icon-title">
                    <div class="scp-alert-icon-box">
                        <x-filament::icon
                            icon="heroicon-o-briefcase"
                            class="scp-alert-icon"
                        />
                    </div>
                    <div>
                        <h3 class="scp-alert-heading">
                            Pengingat Pengisian Jurnal PKL
                        </h3>
                        <p class="scp-alert-subheading">
                            Anda berada dalam periode {{ $pklWindow['event_title'] ?? 'PKL' }}. Segera lengkapi jurnal kegiatan PKL sebelum batas waktu 1 hari berakhir.
                        </p>
                    </div>
                </div>
                <x-filament::badge color="warning" size="sm">
                    {{ count($pklWindow['pending_dates']) }} Hari Belum Diisi
                </x-filament::badge>
            </div>

            <div class="scp-alert-list">
                @foreach ($pklWindow['pending_dates'] as $pending)
                    <div class="scp-alert-card">
                        <div class="scp-alert-card-info">
                            <div class="scp-alert-card-badges">
                                <span class="scp-alert-card-subject">
                                    Jurnal PKL: {{ $pending['date_label'] }}
                                </span>
                                <x-filament::badge color="info" size="sm">
                                    {{ $pklWindow['event_title'] ?? 'PKL' }}
                                </x-filament::badge>
                            </div>
                            <div class="scp-alert-card-time">
                                Batas pengisian: <strong>{{ $pending['deadline_label'] }}</strong>
                            </div>
                        </div>

                        <div class="scp-alert-card-action">
                            <x-filament::button
                                tag="a"
                                href="{{ \App\Filament\Resources\PklJournals\PklJournalResource::getUrl('create', ['date' => $pending['date']]) }}"
                                size="xs"
                                color="warning"
                                icon="heroicon-o-pencil-square"
                            >
                                Isi Jurnal PKL
                            </x-filament::button>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif
    </div>
</x-filament-widgets::widget>
