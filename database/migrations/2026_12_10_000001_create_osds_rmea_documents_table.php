<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('osds_rmea_documents', function (Blueprint $table): void {
            $table->id();
            $table->string('school_division');
            $table->unsignedSmallInteger('fiscal_year')->default(2027);
            $table->unsignedTinyInteger('quarter');
            $table->json('cell_data')->nullable();
            $table->string('uploaded_file_path')->nullable();
            $table->string('uploaded_file_name')->nullable();
            $table->timestamps();

            $table->unique(
                ['school_division', 'fiscal_year', 'quarter'],
                'osds_rmea_division_year_quarter_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('osds_rmea_documents');
    }
};
