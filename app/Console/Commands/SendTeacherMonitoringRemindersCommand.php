<?php

namespace App\Console\Commands;

use App\Filament\Resources\PklMonitoringReports\PklMonitoringReportResource;
use App\Models\PklMonitoringReport;
use App\Models\PklPlacement;
use App\Models\User;
use App\Services\PklService;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Notifications\DatabaseNotification;
use Filament\Notifications\Notification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SendTeacherMonitoringRemindersCommand extends Command
{
    protected $signature = 'pkl:send-teacher-monitoring-reminders {--force : Kirim pengingat walaupun bukan awal bulan (untuk pengujian)}';

    protected $description = 'Mengirim pengingat awal bulan pengisian Jurnal Guru PKL (Monitoring) kepada guru pembimbing PKL aktif.';

    public function handle(PklService $pklService): int
    {
        $now = Carbon::now('Asia/Jakarta');

        if (! $this->option('force') && $now->isWeekend()) {
            $this->info('Lewati: pengingat monitoring guru tidak dikirim pada hari Sabtu dan Minggu.');

            return self::SUCCESS;
        }

        if (! $this->option('force') && $now->day > 3) {
            $this->info('Lewati: pengingat monitoring guru hanya dijadwalkan pada awal bulan (tanggal 1 sampai 3).');

            return self::SUCCESS;
        }

        $monthKey = $now->format('Y-m');
        $monthLabel = $now->copy()->locale('id')->translatedFormat('F Y');

        $placements = PklPlacement::query()
            ->where('status', 'Aktif')
            ->whereNotNull('supervisor_teacher_id')
            ->with(['supervisorTeacher', 'dudi', 'student.classroom.classLevel'])
            ->get();

        $dudisByTeacher = [];

        foreach ($placements as $placement) {
            $teacher = $placement->supervisorTeacher;
            $dudi = $placement->dudi;
            if (! $teacher || $teacher->status !== 'Aktif' || ! $dudi) {
                continue;
            }

            $period = $pklService->resolvePklPeriodForPlacement($placement);
            if ($period['start_date'] && $period['end_date']) {
                $startMonth = $period['start_date']->copy()->startOfMonth();
                $endMonth = $period['end_date']->copy()->endOfMonth();
                if ($now->lt($startMonth) || $now->gt($endMonth)) {
                    continue;
                }
            }

            $dudisByTeacher[$teacher->id]['teacher'] = $teacher;
            $dudisByTeacher[$teacher->id]['dudis'][$dudi->id] = $dudi->name;
        }

        $sentCount = 0;

        foreach ($dudisByTeacher as $teacherId => $entry) {
            /** @var User $teacher */
            $teacher = $entry['teacher'];
            /** @var array<int, string> $dudis */
            $dudis = $entry['dudis'];

            $alreadyNotified = DB::table('notifications')
                ->where('notifiable_type', User::class)
                ->where('notifiable_id', $teacherId)
                ->where('data', 'like', '%"pkl_monitoring_reminder_month":"'.$monthKey.'"%')
                ->exists();

            if ($alreadyNotified) {
                continue;
            }

            $filledDudiIds = PklMonitoringReport::query()
                ->where('teacher_id', $teacherId)
                ->whereIn('dudi_id', array_keys($dudis))
                ->whereYear('date', $now->year)
                ->whereMonth('date', $now->month)
                ->pluck('dudi_id')
                ->unique()
                ->all();

            $pendingDudiNames = array_values(array_diff_key($dudis, array_flip($filledDudiIds)));
            if (empty($pendingDudiNames)) {
                continue;
            }

            $dudiPreview = implode(', ', array_slice($pendingDudiNames, 0, 3));
            if (count($pendingDudiNames) > 3) {
                $dudiPreview .= ' dan '.(count($pendingDudiNames) - 3).' DUDI lainnya';
            }

            $createUrl = PklMonitoringReportResource::getUrl('create');

            $notification = Notification::make()
                ->title("Pengingat Monitoring PKL Bulan {$monthLabel}")
                ->body("Awal bulan telah tiba. Mohon jadwalkan dan isi Jurnal Guru PKL (Penyerahan / Monitoring / Penarikan) untuk DUDI bimbingan Anda: {$dudiPreview}.")
                ->warning()
                ->icon('heroicon-o-clipboard-document-list')
                ->actions([
                    Action::make('fill_monitoring_report')
                        ->label('Isi Jurnal Guru PKL')
                        ->url($createUrl)
                        ->button(),
                ])
                ->toDatabase();

            $notificationData = $notification->data;
            $notificationData['pkl_monitoring_reminder_month'] = $monthKey;

            $teacher->notifications()->create([
                'id' => Str::uuid()->toString(),
                'type' => DatabaseNotification::class,
                'data' => $notificationData,
            ]);

            $sentCount++;
        }

        $this->info("Pengingat monitoring awal bulan terkirim ke {$sentCount} guru pembimbing.");

        return self::SUCCESS;
    }
}
