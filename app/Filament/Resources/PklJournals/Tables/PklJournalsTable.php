<?php

namespace App\Filament\Resources\PklJournals\Tables;

use App\Models\PklJournal;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;

class PklJournalsTable
{
    public static function configure(Table $table): Table
    {
        /** @var User|null $user */
        $user = Auth::user();
        $isStudent = $user && ($user->hasRole('Siswa') || $user->role?->name === 'Siswa');

        return $table
            ->defaultSort('date', 'desc')
            ->columns([
                TextColumn::make('date')
                    ->label('Tanggal')
                    ->date('d M Y')
                    ->sortable(),

                TextColumn::make('student.full_name')
                    ->label('Nama Siswa')
                    ->searchable()
                    ->sortable()
                    ->hidden($isStudent),

                TextColumn::make('classroom.name')
                    ->label('Kelas')
                    ->badge()
                    ->color('info')
                    ->sortable()
                    ->hidden($isStudent),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'Hadir' => 'success',
                        'Sakit' => 'warning',
                        'Izin' => 'info',
                        default => 'gray',
                    }),

                TextColumn::make('work_mode')
                    ->label('Mode Kerja')
                    ->badge()
                    ->placeholder('-')
                    ->color(fn (?string $state): string => match ($state) {
                        'WFO' => 'success',
                        'WFA' => 'info',
                        'WFC' => 'primary',
                        'WFH' => 'warning',
                        default => 'gray',
                    }),

                TextColumn::make('validation_status')
                    ->label('Validasi')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'approved' => 'Disetujui',
                        'rejected' => 'Ditolak',
                        default => 'Menunggu',
                    })
                    ->color(fn (?string $state): string => match ($state) {
                        'approved' => 'success',
                        'rejected' => 'danger',
                        default => 'gray',
                    }),

                TextColumn::make('resolved_workplace_name')
                    ->label('Tempat PKL / DUDI')
                    ->state(fn ($record): ?string => $record->dudi?->name ?? $record->workplace_name)
                    ->limit(28)
                    ->searchable(query: function ($query, string $search) {
                        $query->where('workplace_name', 'like', "%{$search}%")
                            ->orWhereHas('dudi', fn ($q) => $q->where('name', 'like', "%{$search}%"));
                    })
                    ->placeholder('-'),

                TextColumn::make('activity_description')
                    ->label('Uraian Kegiatan')
                    ->limit(40)
                    ->wrap(),

                ImageColumn::make('activity_photo')
                    ->label('Foto')
                    ->disk('public')
                    ->circular(),

                TextColumn::make('submitted_at')
                    ->label('Waktu Kirim')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Filter::make('period')
                    ->label('Bulan & Tahun')
                    ->form([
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
                            ->placeholder('Semua Bulan'),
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
                            ->placeholder('Semua Tahun'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when($data['month'] ?? null, fn (Builder $q, $month) => $q->whereMonth('date', (int) $month))
                            ->when($data['year'] ?? null, fn (Builder $q, $year) => $q->whereYear('date', (int) $year));
                    }),
                SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        'Hadir' => 'Hadir',
                        'Sakit' => 'Sakit',
                        'Izin' => 'Izin',
                    ]),
                SelectFilter::make('work_mode')
                    ->label('Mode Kerja')
                    ->options([
                        'WFO' => 'WFO',
                        'WFA' => 'WFA',
                        'WFC' => 'WFC',
                        'WFH' => 'WFH',
                    ]),
                SelectFilter::make('validation_status')
                    ->label('Status Validasi')
                    ->options([
                        'pending' => 'Menunggu',
                        'approved' => 'Disetujui',
                        'rejected' => 'Ditolak',
                    ]),
                SelectFilter::make('classroom_id')
                    ->label('Kelas')
                    ->relationship('classroom', 'name', function (Builder $query): Builder {
                        /** @var User|null $user */
                        $user = Auth::user();
                        if (! $user) {
                            return $query->whereRaw('1 = 0');
                        }

                        $isAdmin = $user->hasAnyRole(['Super Admin', 'Waka Kurikulum'])
                            || in_array($user->role?->name, ['Super Admin', 'Waka Kurikulum'], true);

                        if ($isAdmin) {
                            return $query->orderBy('name');
                        }

                        if ($user->isIndustryMentor()) {
                            $dudiIds = $user->managedDudis()->pluck('id')->all();
                            if (empty($dudiIds)) {
                                return $query->whereRaw('1 = 0');
                            }

                            $classroomIds = \App\Models\PklPlacement::query()
                                ->whereIn('dudi_id', $dudiIds)
                                ->where('status', '!=', 'Dibatalkan')
                                ->with('student:id,classroom_id')
                                ->get()
                                ->pluck('student.classroom_id')
                                ->filter()
                                ->unique()
                                ->values()
                                ->all();

                            return ! empty($classroomIds)
                                ? $query->whereIn('classrooms.id', $classroomIds)->orderBy('name')
                                : $query->whereRaw('1 = 0');
                        }

                        $classroomIds = [];
                        if ($user->hasRole('Wali Kelas') || $user->role?->name === 'Wali Kelas') {
                            $classroomIds = $user->classrooms()->pluck('classrooms.id')->all();
                            if ($user->classroom_id) {
                                $classroomIds[] = $user->classroom_id;
                            }
                        }

                        if ($user->isPklSupervisor()) {
                            $supClassroomIds = $user->supervisedPklPlacements()
                                ->where('status', '!=', 'Dibatalkan')
                                ->with('student:id,classroom_id')
                                ->get()
                                ->pluck('student.classroom_id')
                                ->filter()
                                ->all();
                            $classroomIds = array_merge($classroomIds, $supClassroomIds);
                        }

                        $classroomIds = array_values(array_unique($classroomIds));

                        return ! empty($classroomIds)
                            ? $query->whereIn('classrooms.id', $classroomIds)->orderBy('name')
                            : $query->whereRaw('1 = 0');
                    })
                    ->visible(! $isStudent),
                SelectFilter::make('dudi_id')
                    ->label('DUDI / Industri')
                    ->relationship('dudi', 'name', function (Builder $query): Builder {
                        /** @var User|null $user */
                        $user = Auth::user();
                        if (! $user) {
                            return $query->whereRaw('1 = 0');
                        }

                        $isAdmin = $user->hasAnyRole(['Super Admin', 'Waka Kurikulum'])
                            || in_array($user->role?->name, ['Super Admin', 'Waka Kurikulum'], true);

                        if ($isAdmin) {
                            return $query->orderBy('name');
                        }

                        if ($user->isIndustryMentor()) {
                            $dudiIds = $user->managedDudis()->pluck('id')->all();

                            return ! empty($dudiIds)
                                ? $query->whereIn('dudis.id', $dudiIds)->orderBy('name')
                                : $query->whereRaw('1 = 0');
                        }

                        $dudiIds = [];
                        if ($user->isPklSupervisor()) {
                            $dudiIds = $user->supervisedPklPlacements()
                                ->where('status', '!=', 'Dibatalkan')
                                ->pluck('dudi_id')
                                ->filter()
                                ->all();
                        }

                        if ($user->hasRole('Wali Kelas') || $user->role?->name === 'Wali Kelas') {
                            $classroomIds = $user->classrooms()->pluck('classrooms.id')->all();
                            if ($user->classroom_id) {
                                $classroomIds[] = $user->classroom_id;
                            }
                            if (! empty($classroomIds)) {
                                $waliDudiIds = \App\Models\PklPlacement::query()
                                    ->where('status', '!=', 'Dibatalkan')
                                    ->whereHas('student', fn (Builder $sq) => $sq->whereIn('classroom_id', array_unique($classroomIds)))
                                    ->pluck('dudi_id')
                                    ->filter()
                                    ->all();
                                $dudiIds = array_merge($dudiIds, $waliDudiIds);
                            }
                        }

                        $dudiIds = array_values(array_unique($dudiIds));

                        return ! empty($dudiIds)
                            ? $query->whereIn('dudis.id', $dudiIds)->orderBy('name')
                            : $query->whereRaw('1 = 0');
                    })
                    ->visible(function () use ($isStudent): bool {
                        if ($isStudent) {
                            return false;
                        }

                        /** @var User|null $user */
                        $user = Auth::user();
                        if ($user && $user->isIndustryMentor()) {
                            return $user->managedDudis()->count() > 1;
                        }

                        return true;
                    }),
            ])
            ->recordActions([
                ViewAction::make()->label('Detail'),
                Action::make('download_photo')
                    ->label('Download Foto')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('info')
                    ->visible(fn (PklJournal $record): bool => filled($record->activity_photo))
                    ->url(fn (PklJournal $record): string => route('pkl-journals.download-photo', $record))
                    ->openUrlInNewTab(),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('download_photos_bulk')
                        ->label('Download Foto Terpilih (ZIP)')
                        ->icon('heroicon-o-archive-box-arrow-down')
                        ->color('info')
                        ->action(function (Collection $records) {
                            $ids = $records->filter(fn (PklJournal $r) => filled($r->activity_photo))
                                ->pluck('id')
                                ->implode(',');

                            if ($ids === '') {
                                return null;
                            }

                            return redirect()->to(route('pkl-journals.download-photos-bulk', ['ids' => $ids]));
                        }),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
