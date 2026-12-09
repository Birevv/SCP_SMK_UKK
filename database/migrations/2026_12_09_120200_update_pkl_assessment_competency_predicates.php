<?php

use App\Models\PklAssessment;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pkl_assessments')) {
            return;
        }

        PklAssessment::query()->chunkById(100, function ($assessments): void {
            foreach ($assessments as $assessment) {
                $newPredicate = PklAssessment::resolvePredicate((float) $assessment->final_score);
                if ($assessment->predicate !== $newPredicate) {
                    $assessment->updateQuietly(['predicate' => $newPredicate]);
                }
            }
        });
    }

    public function down(): void
    {
        // Tidak perlu revert sinkronisasi teks kesimpulan kompetensi.
    }
};
