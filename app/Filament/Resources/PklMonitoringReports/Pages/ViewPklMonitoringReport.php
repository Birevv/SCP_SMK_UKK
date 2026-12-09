<?php

namespace App\Filament\Resources\PklMonitoringReports\Pages;

use App\Filament\Resources\PklMonitoringReports\PklMonitoringReportResource;
use App\Models\PklMonitoringReport;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewPklMonitoringReport extends ViewRecord
{
    protected static string $resource = PklMonitoringReportResource::class;

    protected function getHeaderActions(): array
    {
        /** @var PklMonitoringReport $record */
        $record = $this->record;

        return [
            Action::make('print_sheet')
                ->label('Cetak Lembar Monitoring')
                ->icon('heroicon-o-printer')
                ->color('success')
                ->url(fn (): string => route('pkl-monitoring-reports.print', array_filter([
                    'dudi_id' => $record->dudi_id,
                    'academic_year_id' => $record->academic_year_id,
                ])))
                ->openUrlInNewTab(),
            EditAction::make(),
        ];
    }
}
