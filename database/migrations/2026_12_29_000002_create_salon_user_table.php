<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('salon_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('salon_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 40)->default('client');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['salon_id', 'user_id']);
            $table->index(['user_id', 'is_active']);
        });

        DB::table('users')
            ->whereNotNull('salon_id')
            ->where('role', '!=', 'platform_admin')
            ->orderBy('id')
            ->chunk(500, function ($users) {
                foreach ($users as $user) {
                    DB::table('salon_user')->insertOrIgnore([
                        'salon_id' => $user->salon_id,
                        'user_id' => $user->id,
                        'role' => in_array($user->role, [
                            'salon_owner', 'salon_admin', 'professional', 'client'
                        ], true) ? $user->role : 'client',
                        'is_active' => (bool) $user->is_active,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('salon_user');
    }
};
