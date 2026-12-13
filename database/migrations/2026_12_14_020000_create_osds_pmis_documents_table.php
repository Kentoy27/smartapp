<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('osds_pmis_documents', function (Blueprint $table) {
            $table->id();
            $table->string('school_division', 32);
            $table->unsignedSmallInteger('fiscal_year');
            $table->json('cell_data');
            $table->string('uploaded_file_path')->nullable();
            $table->string('uploaded_file_name')->nullable();
            $table->unsignedBigInteger('uploaded_file_size')->nullable();
            $table->timestamp('uploaded_at')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['school_division', 'fiscal_year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('osds_pmis_documents');
    }
};
