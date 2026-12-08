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
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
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
                    ->relationship('classroom', 'name')
                    ->visible(! $isStudent),
                SelectFilter::make('dudi_id')
                    ->label('DUDI / Industri')
                    ->relationship('dudi', 'name')
                    ->visible(! $isStudent),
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
