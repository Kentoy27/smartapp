<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_roles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 30);
            $table->timestamps();
            $table->unique(['user_id', 'role']);
        });

        DB::table('users')
            ->select(['id', 'role', 'is_superadmin'])
            ->orderBy('id')
            ->each(function (object $user): void {
                $role = (bool) $user->is_superadmin
                    ? 'superadmin'
                    : ((string) ($user->role ?? '') ?: 'user');

                DB::table('user_roles')->insert([
                    'user_id' => $user->id,
                    'role' => $role,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_roles');
    }
};
