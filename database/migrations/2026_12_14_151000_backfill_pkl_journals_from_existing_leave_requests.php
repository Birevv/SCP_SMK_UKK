<?php

use App\Models\LeaveRequest;
use App\Observers\LeaveRequestObserver;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('leave_requests')
            || ! Schema::hasTable('pkl_journals')
            || ! Schema::hasColumn('pkl_journals', 'leave_request_id')) {
            return;
        }

        $observer = app(LeaveRequestObserver::class);

        LeaveRequest::with('student')
            ->whereIn('status', ['Pending', 'Approved'])
            ->orderBy('id')
            ->chunkById(100, function ($leaves) use ($observer): void {
                foreach ($leaves as $leave) {
                    $observer->syncPklJournals($leave);
                }
            });
    }

    public function down(): void
    {
        // Data backfill tidak perlu dihapus saat rollback karena kolom leave_request_id dikelola migrasi sebelumnya.
    }
};
