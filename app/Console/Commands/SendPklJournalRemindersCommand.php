<?php

namespace App\Console\Commands;

use App\Filament\Resources\PklJournals\PklJournalResource;
use App\Models\User;
use App\Services\PklService;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SendPklJournalRemindersCommand extends Command
{
    protected $signature = 'pkl:send-reminders {--slot=default : Slot pengingat (mis. afternoon, evening)}';

    protected $description = 'Mengirim pengingat pengisian Jurnal PKL kepada siswa yang belum mengisi dalam batas waktu 1 hari.';

    public function handle(PklService $pklService): int
    {
        $now = Carbon::now('Asia/Jakarta');

        if ($now->isWeekend()) {
            $this->info('Lewati: pengingat Jurnal PKL tidak dikirim pada hari Sabtu dan Minggu.');

            return self::SUCCESS;
        }

        $slot = (string) $this->option('slot');
        $todayStr = $now->toDateString();

        $students = User::query()
            ->where('status', 'Aktif')
            ->where(function ($q) {
                $q->whereHas('roles', fn ($rq) => $rq->where('name', 'Siswa'))
                    ->orWhereHas('role', fn ($rq) => $rq->where('name', 'Siswa'));
            })
            ->with(['classroom.classLevel', 'activeClassrooms.classLevel'])
            ->get();

        $sentCount = 0;

        foreach ($students as $student) {
            $window = $pklService->resolvePklJournalWindow($student, $now);

            if (empty($window['is_active']) || empty($window['pending_dates'])) {
                continue;
            }

            // Deduplikasi: jangan kirim ulang jika sudah ada notifikasi PKL pada tanggal & slot yang sama
            $alreadyNotified = DB::table('notifications')
                ->where('notifiable_type', User::class)
                ->where('notifiable_id', $student->id)
                ->whereDate('created_at', $todayStr)
                ->where('data', 'like', '%"pkl_reminder_slot":"'.$slot.'"%')
                ->exists();

            if ($alreadyNotified) {
                continue;
            }

            $pendingFirst = $window['pending_dates'][0];
            $targetDate = $pendingFirst['date'];
            $deadlineLabel = $pendingFirst['deadline_label'];

            $createUrl = PklJournalResource::getUrl('create', ['date' => $targetDate]);

            $notification = Notification::make()
                ->title('Pengingat Jurnal PKL')
                ->body("Anda belum mengisi Jurnal PKL untuk {$pendingFirst['date_label']}. Batas pengisian: {$deadlineLabel}.")
                ->warning()
                ->icon('heroicon-o-briefcase')
                ->actions([
                    Action::make('fill_pkl_journal')
                        ->label('Isi Jurnal PKL')
                        ->url($createUrl)
                        ->button(),
                ])
                ->toDatabase();

            $notificationData = $notification->data;
            $notificationData['pkl_reminder_slot'] = $slot;
            $notificationData['pkl_target_date'] = $targetDate;

            $student->notifications()->create([
                'id' => \Illuminate\Support\Str::uuid()->toString(),
                'type' => \Filament\Notifications\DatabaseNotification::class,
                'data' => $notificationData,
            ]);

            $sentCount++;
        }

        $this->info("Pengingat Jurnal PKL terkirim ke {$sentCount} siswa.");

        return self::SUCCESS;
    }
}
