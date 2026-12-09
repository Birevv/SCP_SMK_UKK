<?php

namespace App\Filament\Resources\PklJournals\Pages;

use App\Filament\Resources\PklJournals\PklJournalResource;
use App\Models\PklPlacement;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Auth;

class ListPklJournals extends ListRecords
{
    protected static string $resource = PklJournalResource::class;

    protected function getHeaderActions(): array
    {
        /** @var User|null $user */
        $user = Auth::user();
        $isStudent = $user && ($user->hasRole('Siswa') || $user->role?->name === 'Siswa');

        return [
            Action::make('download_report_template')
                ->label('Template Laporan PKL')
                ->icon('heroicon-o-document-text')
                ->color('gray')
                ->url(fn (): string => route('pkl.report-template.download'))
                ->openUrlInNewTab(),

            Action::make('export_monthly_journal')
                ->label('Export Jurnal Bulanan')
                ->icon('heroicon-o-document-arrow-down')
                ->color('info')
                ->modalHeading('Download Jurnal PKL per Bulan')
                ->modalDescription('Pilih periode bulan dan format dokumen siap cetak (PDF/Print) atau Excel (.xlsx) lengkap dengan rekap kehadiran dan blok tanda tangan.')
                ->form([
                    Select::make('student_id')
                        ->label('Siswa')
                        ->visible(! $isStudent)
                        ->required(! $isStudent)
                        ->searchable()
                        ->options(function () use ($user): array {
                            if (! $user) {
                                return [];
                            }

                            $isAdmin = $user->hasAnyRole(['Super Admin', 'Waka Kurikulum'])
                                || in_array($user->role?->name, ['Super Admin', 'Waka Kurikulum'], true);

                            if ($isAdmin) {
                                return User::whereHas('role', fn ($q) => $q->where('name', 'Siswa'))
                                    ->orderBy('full_name')
                                    ->pluck('full_name', 'id')
                                    ->all();
                            }

                            if ($user->isIndustryMentor()) {
                                $dudiIds = $user->managedDudis()->pluck('id')->all();
                                $studentIds = PklPlacement::whereIn('dudi_id', $dudiIds)->pluck('student_id')->unique()->all();

                                return User::whereIn('id', $studentIds)->orderBy('full_name')->pluck('full_name', 'id')->all();
                            }

                            if ($user->isPklSupervisor()) {
                                $studentIds = $user->supervisedPklPlacements()
                                    ->where('status', '!=', 'Dibatalkan')
                                    ->pluck('student_id')
                                    ->unique()
                                    ->all();

                                return User::whereIn('id', $studentIds)->orderBy('full_name')->pluck('full_name', 'id')->all();
                            }

                            $classroomIds = $user->classrooms()->pluck('classrooms.id')->all();
                            if ($user->classroom_id) {
                                $classroomIds[] = $user->classroom_id;
                            }

                            return User::whereIn('classroom_id', array_unique($classroomIds))
                                ->whereHas('role', fn ($q) => $q->where('name', 'Siswa'))
                                ->orderBy('full_name')
                                ->pluck('full_name', 'id')
                                ->all();
                        }),

                    Select::make('month')
                        ->label('Bulan')
                        ->options([
                            1 => 'Januari',
                            2 => 'Februari',
                            3 => 'Maret',
                            4 => 'April',
                            5 => 'Mei',
                            6 => 'Juni',
                            7 => 'Juli',
                            8 => 'Agustus',
                            9 => 'September',
                            10 => 'Oktober',
                            11 => 'November',
                            12 => 'Desember',
                        ])
                        ->default((int) now('Asia/Jakarta')->month)
                        ->required(),

                    Select::make('year')
                        ->label('Tahun')
                        ->options(function (): array {
                            $current = (int) now('Asia/Jakarta')->year;
                            $years = [];
                            for ($y = $current - 1; $y <= $current + 2; $y++) {
                                $years[$y] = (string) $y;
                            }

                            return $years;
                        })
                        ->default((int) now('Asia/Jakarta')->year)
                        ->required(),

                    Select::make('format')
                        ->label('Format Export')
                        ->options([
                            'print' => 'PDF / Siap Cetak (A4)',
                            'excel' => 'Microsoft Excel (.xlsx)',
                        ])
                        ->default('print')
                        ->required(),
                ])
                ->action(function (array $data) use ($isStudent, $user) {
                    $params = [
                        'month' => (int) $data['month'],
                        'year' => (int) $data['year'],
                        'student_id' => $isStudent ? $user?->id : (int) ($data['student_id'] ?? 0),
                    ];

                    $routeName = ($data['format'] ?? 'print') === 'excel'
                        ? 'pkl-journals.export-monthly-excel'
                        : 'pkl-journals.export-monthly-print';

                    return redirect()->to(route($routeName, $params));
                }),

            CreateAction::make()
                ->label('Isi Jurnal PKL'),
        ];
    }
}
