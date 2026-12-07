<?php

namespace App\Filament\Widgets;

use App\Models\User;
use App\Services\PklService;
use Filament\Facades\Filament;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Auth;

class UnfilledPklJournalAlertWidget extends Widget
{
    protected string $view = 'filament.widgets.unfilled-pkl-journal-alert-widget';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = -1;

    public static function canView(): bool
    {
        /** @var User|null $user */
        $user = Auth::user() ?? Filament::auth()?->user();
        if (! $user) {
            return false;
        }

        if (! ($user->hasRole('Siswa') || $user->role?->name === 'Siswa')) {
            return false;
        }

        return app(PklService::class)->isStudentInPklWindow($user);
    }

    public function getViewData(): array
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            return [
                'pklWindow' => ['is_active' => false, 'pending_dates' => []],
            ];
        }

        return [
            'pklWindow' => app(PklService::class)->resolvePklJournalWindow($user),
        ];
    }
}
