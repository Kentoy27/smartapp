<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('opcrf_submissions', 'opcrf_year')) {
            Schema::table('opcrf_submissions', function (Blueprint $table) {
                $table->unsignedSmallInteger('opcrf_year')->nullable()->after('opcrf_part');
                $table->index('opcrf_year', 'opcrf_submissions_year_index');
            });
        }

        DB::table('opcrf_submissions')
            ->whereNull('opcrf_year')
            ->orderBy('id')
            ->get(['id', 'submitted_at'])
            ->each(function (object $submission): void {
                $year = $submission->submitted_at
                    ? (int) substr((string) $submission->submitted_at, 0, 4)
                    : (int) now()->format('Y');

                DB::table('opcrf_submissions')
                    ->where('id', $submission->id)
                    ->update(['opcrf_year' => $year]);
            });

    }

    public function down(): void
    {
        if (Schema::hasColumn('opcrf_submissions', 'opcrf_year')) {
            Schema::table('opcrf_submissions', function (Blueprint $table) {
                $table->dropIndex('opcrf_submissions_year_index');
                $table->dropColumn('opcrf_year');
            });
        }
    }
};
