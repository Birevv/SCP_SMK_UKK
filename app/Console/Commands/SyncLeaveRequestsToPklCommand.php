<?php

namespace App\Console\Commands;

use App\Models\LeaveRequest;
use App\Observers\LeaveRequestObserver;
use Illuminate\Console\Command;

class SyncLeaveRequestsToPklCommand extends Command
{
    protected $signature = 'pkl:sync-leave-requests';

    protected $description = 'Sinkronkan seluruh Surat Izin / Sakit (Pending & Approved) siswa PKL yang sudah ada ke Jurnal PKL & Dashboard PKL.';

    public function handle(LeaveRequestObserver $observer): int
    {
        $leaves = LeaveRequest::with('student')
            ->whereIn('status', ['Pending', 'Approved'])
            ->orderBy('id')
            ->get();

        $syncedCount = 0;
        foreach ($leaves as $leave) {
            $observer->syncPklJournals($leave);
            $syncedCount++;
        }

        $this->info("Selesai menyinkronkan {$syncedCount} pengajuan Surat Izin / Sakit ke Jurnal PKL.");

        return self::SUCCESS;
    }
}
