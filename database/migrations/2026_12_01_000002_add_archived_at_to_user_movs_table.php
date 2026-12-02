<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('user_movs', 'archived_at')) {
            Schema::table('user_movs', function (Blueprint $table): void {
                $table->timestamp('archived_at')->nullable()->after('uploaded_at');
                $table->index(['user_id', 'archived_at'], 'user_movs_user_archived_index');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('user_movs', 'archived_at')) {
            Schema::table('user_movs', function (Blueprint $table): void {
                $table->dropIndex('user_movs_user_archived_index');
                $table->dropColumn('archived_at');
            });
        }
    }
};
