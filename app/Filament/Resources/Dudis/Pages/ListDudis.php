<?php

namespace App\Filament\Resources\Dudis\Pages;

use App\Filament\Resources\Dudis\DudiResource;
use App\Models\AcademicYear;
use App\Models\User;
use App\Services\PklImportService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class ListDudis extends ListRecords
{
    protected static string $resource = DudiResource::class;

    protected function canManageImport(): bool
    {
        /** @var User|null $user */
        $user = Auth::user();

        return $user !== null && (
            $user->hasAnyRole(['Super Admin', 'Waka Kurikulum'])
            || in_array($user->role?->name, ['Super Admin', 'Waka Kurikulum'], true)
        );
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('download_pkl_template')
                ->label('Template Import PKL')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->visible(fn () => $this->canManageImport())
                ->action(function () {
                    $csv = app(PklImportService::class)->generatePlacementsTemplateCsv();

                    return response()->streamDownload(function () use ($csv) {
                        echo $csv;
                    }, 'Template_Import_DUDI_dan_Penempatan_PKL.csv', [
                        'Content-Type' => 'text/csv; charset=UTF-8',
                    ]);
                }),

            Action::make('import_pkl_unified')
                ->label('Import DUDI & Penempatan PKL')
                ->icon('heroicon-o-arrow-up-tray')
                ->color('success')
                ->visible(fn () => $this->canManageImport())
                ->modalHeading('Import Terpadu DUDI, Guru Pembimbing & Penempatan PKL')
                ->modalDescription('Unggah file Excel (.xlsx/.xls) atau CSV pemetaan PKL. Sistem otomatis membuat/memperbarui data DUDI, akun Pembimbing Industri (password: password), relasi Guru Pembimbing, dan langsung mengisi data Penempatan PKL seluruh siswa.')
                ->form([
                    FileUpload::make('file')
                        ->label('File Excel / CSV Pemetaan PKL')
                        ->disk('local')
                        ->directory('pkl_imports')
                        ->acceptedFileTypes([
                            'text/csv',
                            'text/plain',
                            'application/vnd.ms-excel',
                            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                        ])
                        ->required(),
                    Select::make('academic_year_id')
                        ->label('Tahun Ajaran')
                        ->options(fn () => AcademicYear::orderByDesc('is_active')->orderByDesc('id')->pluck('name', 'id'))
                        ->default(fn () => AcademicYear::getActiveId())
                        ->searchable(),
                    Toggle::make('auto_generate_accounts')
                        ->label('Auto-Generate Akun Pembimbing Industri')
                        ->helperText('Otomatis membuat akun Pembimbing Industri (username slug PT, password default: password) jika belum ada.')
                        ->default(true),
                ])
                ->action(function (array $data): void {
                    $path = Storage::disk('local')->path($data['file']);

                    try {
                        $result = app(PklImportService::class)->importPlacements(
                            $path,
                            isset($data['academic_year_id']) ? (int) $data['academic_year_id'] : null,
                            (bool) ($data['auto_generate_accounts'] ?? true)
                        );

                        $accCount = count($result['generated_accounts']);
                        $failCount = count($result['failed_rows']);
                        $warnCount = count($result['warnings']);

                        $body = "DUDI baru: {$result['created_dudis']} (diperbarui: {$result['updated_dudis']}), Penempatan baru: {$result['created_placements']} (diperbarui: {$result['updated_placements']}), Akun industri dibuat: {$accCount}.";
                        if ($warnCount > 0) {
                            $body .= " Catatan guru: {$warnCount}.";
                        }
                        if ($failCount > 0) {
                            $sampleErrors = collect($result['failed_rows'])
                                ->take(3)
                                ->map(fn ($e) => "Baris {$e['row']}: {$e['reason']}")
                                ->implode(' | ');
                            $body .= " Gagal: {$failCount} baris ({$sampleErrors}).";
                        }

                        Notification::make()
                            ->title($failCount > 0 ? 'Import PKL Selesai dengan Catatan' : 'Import DUDI & Penempatan PKL Berhasil')
                            ->body($body)
                            ->status($failCount > 0 ? 'warning' : 'success')
                            ->persistent()
                            ->send();
                    } finally {
                        Storage::disk('local')->delete($data['file']);
                    }
                }),

            CreateAction::make()->label('Tambah DUDI'),
        ];
    }
}
