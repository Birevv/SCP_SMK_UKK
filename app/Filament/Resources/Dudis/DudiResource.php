<?php

namespace App\Filament\Resources\Dudis;

use App\Filament\Resources\Dudis\Pages\CreateDudi;
use App\Filament\Resources\Dudis\Pages\EditDudi;
use App\Filament\Resources\Dudis\Pages\ListDudis;
use App\Models\Dudi;
use App\Models\User;
use App\Services\DudiAccountService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use UnitEnum;

class DudiResource extends Resource
{
    protected static ?string $model = Dudi::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-building-office-2';

    protected static UnitEnum|string|null $navigationGroup = 'Manajemen PKL';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'DUDI / Industri';

    protected static ?string $pluralModelLabel = 'Data DUDI / Industri';

    protected static ?string $navigationLabel = 'Data DUDI / Industri';

    public static function shouldRegisterNavigation(): bool
    {
        return static::canViewAny();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('code')
                    ->label('Kode DUDI / PT (Opsional)')
                    ->placeholder('Contoh: PT-TN01')
                    ->maxLength(50)
                    ->unique(ignoreRecord: true)
                    ->helperText('Jika diisi, username akun Pembimbing Industri akan diambil dari kode ini.'),

                TextInput::make('name')
                    ->label('Nama Instansi / DUDI')
                    ->placeholder('Contoh: PT Teknologi Nusantara')
                    ->required()
                    ->maxLength(150)
                    ->unique(ignoreRecord: true)
                    ->helperText('Perubahan nama DUDI di sini otomatis tersinkron ke seluruh jurnal & penempatan PKL.'),

                TextInput::make('contact_person')
                    ->label('Nama Pembimbing Lapangan / PIC')
                    ->placeholder('Contoh: Budi Santoso')
                    ->maxLength(120),

                TextInput::make('phone')
                    ->label('Nomor Telepon / WhatsApp')
                    ->tel()
                    ->maxLength(30),

                TextInput::make('industry_mentor_username')
                    ->label('Username Akun Industri')
                    ->placeholder('Contoh: bmt_umy')
                    ->maxLength(50)
                    ->regex('/^[a-zA-Z0-9._-]+$/')
                    ->validationMessages([
                        'regex' => 'Username hanya boleh berisi huruf, angka, titik (.), garis bawah (_), atau tanda hubung (-), tanpa spasi.',
                        'unique' => 'Username tersebut sudah digunakan oleh akun lain.',
                    ])
                    ->rule(fn (?Dudi $record) => Rule::unique('users', 'username')->ignore($record?->industry_mentor_user_id))
                    ->helperText('Username login untuk akun Pembimbing Industri yang terhubung dengan DUDI ini.')
                    ->required(fn (?Dudi $record): bool => filled($record?->industry_mentor_user_id))
                    ->visible(fn (?Dudi $record): bool => filled($record?->industry_mentor_user_id))
                    ->dehydrated(false),

                Textarea::make('address')
                    ->label('Alamat Lengkap DUDI')
                    ->rows(3)
                    ->columnSpanFull(),

                Toggle::make('is_active')
                    ->label('Status DUDI Aktif')
                    ->default(true),

                Toggle::make('auto_create_account')
                    ->label('Auto-Generate Akun Pembimbing Industri')
                    ->helperText('Otomatis membuat akun login Pembimbing Industri (username dari kode/nama PT, password default: password).')
                    ->default(true)
                    ->dehydrated(false)
                    ->visibleOn('create'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label('Nama DUDI / Industri')
                    ->searchable()
                    ->sortable()
                    ->weight('semibold'),

                TextColumn::make('contact_person')
                    ->label('Pembimbing Lapangan')
                    ->placeholder('-')
                    ->searchable(),

                TextColumn::make('industryMentor.username')
                    ->label('Akun Industri (Username)')
                    ->badge()
                    ->color(fn ($state) => $state ? 'success' : 'warning')
                    ->formatStateUsing(fn ($state) => $state ?: 'Belum Ada Akun')
                    ->searchable(),

                TextColumn::make('placements_count')
                    ->label('Siswa PKL')
                    ->counts('placements')
                    ->badge()
                    ->color('info')
                    ->sortable(),

                IconColumn::make('is_active')
                    ->label('Aktif')
                    ->boolean(),
            ])
            ->filters([
                TernaryFilter::make('is_active')
                    ->label('Status Aktif'),
            ])
            ->recordActions([
                Action::make('generate_account')
                    ->label('Buat Akun')
                    ->icon('heroicon-o-user-plus')
                    ->color('success')
                    ->visible(fn (Dudi $record): bool => empty($record->industry_mentor_user_id))
                    ->requiresConfirmation()
                    ->modalHeading('Auto-Generate Akun Pembimbing Industri')
                    ->modalDescription(fn (Dudi $record): string => "Buat akun login Pembimbing Industri untuk {$record->name} dengan password default 'password'?")
                    ->action(function (Dudi $record): void {
                        $result = app(DudiAccountService::class)->ensureIndustryMentorAccount($record);
                        Notification::make()
                            ->success()
                            ->title('Akun Pembimbing Industri Siap')
                            ->body("Username: {$result['user']->username} | Password default: password")
                            ->send();
                    }),
                EditAction::make(),
                DeleteAction::make()
                    ->before(function (DeleteAction $action, Dudi $record): void {
                        $placementCount = $record->placements()->count();
                        if ($placementCount > 0) {
                            Notification::make()
                                ->danger()
                                ->title('DUDI Tidak Dapat Dihapus')
                                ->body("Instansi '{$record->name}' masih memiliki {$placementCount} data penempatan PKL. Pindahkan atau hapus data penempatan terlebih dahulu.")
                                ->send();

                            $action->cancel();
                        }
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->before(function (DeleteBulkAction $action, Collection $records): void {
                            $blockedNames = $records
                                ->filter(fn (Dudi $record): bool => $record->placements()->exists())
                                ->pluck('name')
                                ->values();

                            if ($blockedNames->isNotEmpty()) {
                                $list = $blockedNames->take(3)->implode(', ');
                                $extra = $blockedNames->count() > 3 ? ' dan lainnya' : '';

                                Notification::make()
                                    ->danger()
                                    ->title('Sebagian DUDI Tidak Dapat Dihapus')
                                    ->body("DUDI berikut masih memiliki data penempatan PKL: {$list}{$extra}. Hapus atau pindahkan penempatan terlebih dahulu.")
                                    ->send();

                                $action->cancel();
                            }
                        }),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDudis::route('/'),
            'create' => CreateDudi::route('/create'),
            'edit' => EditDudi::route('/{record}/edit'),
        ];
    }
}
