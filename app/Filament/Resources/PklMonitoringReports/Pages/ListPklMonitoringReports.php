<?php

namespace App\Filament\Resources\PklMonitoringReports\Pages;

use App\Filament\Resources\PklMonitoringReports\PklMonitoringReportResource;
use App\Models\AcademicYear;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Auth;

class ListPklMonitoringReports extends ListRecords
{
    protected static string $resource = PklMonitoringReportResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('print_monitoring_sheet')
                ->label('Cetak Lembar Monitoring')
                ->icon('heroicon-o-printer')
                ->color('info')
                ->modalHeading('Cetak Lembar Monitoring Pembimbing Sekolah')
                ->modalDescription('Pilih instansi / DUDI untuk mencetak Lembar Monitoring Pembimbing Sekolah siap cetak (A4).')
                ->form([
                    Select::make('dudi_id')
                        ->label('Tempat PKL / DUDI')
                        ->options(fn (): array => PklMonitoringReportResource::getAccessibleDudiOptions(Auth::user()))
                        ->searchable()
                        ->required(),

                    Select::make('academic_year_id')
                        ->label('Tahun Ajaran (Opsional)')
                        ->options(fn () => AcademicYear::orderByDesc('is_active')->orderByDesc('id')->pluck('name', 'id'))
                        ->default(fn () => AcademicYear::getActiveId())
                        ->placeholder('Semua Tahun Ajaran'),
                ])
                ->action(function (array $data) {
                    return redirect()->to(route('pkl-monitoring-reports.print', array_filter([
                        'dudi_id' => (int) ($data['dudi_id'] ?? 0),
                        'academic_year_id' => $data['academic_year_id'] ?? null,
                    ])));
                }),

            CreateAction::make()
                ->label('Isi Jurnal Guru PKL'),
        ];
    }
}
