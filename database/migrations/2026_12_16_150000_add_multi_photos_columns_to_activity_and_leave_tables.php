<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pkl_journals') && ! Schema::hasColumn('pkl_journals', 'activity_photos')) {
            Schema::table('pkl_journals', function (Blueprint $table) {
                $table->json('activity_photos')->nullable()->after('activity_photo');
            });
        }

        if (Schema::hasTable('journals') && ! Schema::hasColumn('journals', 'activity_photos')) {
            Schema::table('journals', function (Blueprint $table) {
                $table->json('activity_photos')->nullable()->after('activity_photo');
            });
        }

        if (Schema::hasTable('pkl_monitoring_reports') && ! Schema::hasColumn('pkl_monitoring_reports', 'activity_photos')) {
            Schema::table('pkl_monitoring_reports', function (Blueprint $table) {
                $table->json('activity_photos')->nullable()->after('activity_photo');
            });
        }

        if (Schema::hasTable('leave_requests') && ! Schema::hasColumn('leave_requests', 'attachment_photos')) {
            Schema::table('leave_requests', function (Blueprint $table) {
                $table->json('attachment_photos')->nullable()->after('attachment_photo');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('pkl_journals') && Schema::hasColumn('pkl_journals', 'activity_photos')) {
            Schema::table('pkl_journals', function (Blueprint $table) {
                $table->dropColumn('activity_photos');
            });
        }

        if (Schema::hasTable('journals') && Schema::hasColumn('journals', 'activity_photos')) {
            Schema::table('journals', function (Blueprint $table) {
                $table->dropColumn('activity_photos');
            });
        }

        if (Schema::hasTable('pkl_monitoring_reports') && Schema::hasColumn('pkl_monitoring_reports', 'activity_photos')) {
            Schema::table('pkl_monitoring_reports', function (Blueprint $table) {
                $table->dropColumn('activity_photos');
            });
        }

        if (Schema::hasTable('leave_requests') && Schema::hasColumn('leave_requests', 'attachment_photos')) {
            Schema::table('leave_requests', function (Blueprint $table) {
                $table->dropColumn('attachment_photos');
            });
        }
    }
};
