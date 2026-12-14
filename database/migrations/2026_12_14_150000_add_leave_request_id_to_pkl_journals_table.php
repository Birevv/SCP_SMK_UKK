<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pkl_journals', function (Blueprint $table) {
            if (! Schema::hasColumn('pkl_journals', 'leave_request_id')) {
                $table->foreignId('leave_request_id')
                    ->nullable()
                    ->after('pkl_placement_id')
                    ->constrained('leave_requests')
                    ->nullOnDelete();
                $table->index('leave_request_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('pkl_journals', function (Blueprint $table) {
            if (Schema::hasColumn('pkl_journals', 'leave_request_id')) {
                $table->dropConstrainedForeignId('leave_request_id');
            }
        });
    }
};
