<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pkl_journals', function (Blueprint $table) {
            $table->enum('work_mode', ['WFO', 'WFA', 'WFC', 'WFH'])->nullable()->default('WFO')->after('status');
            $table->enum('validation_status', ['pending', 'approved', 'rejected'])->default('pending')->after('submitted_at');
            $table->foreignId('validated_by')->nullable()->after('validation_status')->constrained('users')->nullOnDelete();
            $table->timestamp('validated_at')->nullable()->after('validated_by');
            $table->timestamp('edited_at')->nullable()->after('validated_at');
            $table->json('edit_logs')->nullable()->after('edited_at');

            $table->index('work_mode');
            $table->index('validation_status');
        });
    }

    public function down(): void
    {
        Schema::table('pkl_journals', function (Blueprint $table) {
            $table->dropIndex(['work_mode']);
            $table->dropIndex(['validation_status']);
            $table->dropConstrainedForeignId('validated_by');
            $table->dropColumn([
                'work_mode',
                'validation_status',
                'validated_at',
                'edited_at',
                'edit_logs',
            ]);
        });
    }
};
