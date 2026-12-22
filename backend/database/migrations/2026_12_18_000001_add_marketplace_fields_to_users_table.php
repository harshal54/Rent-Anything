<?php

use App\Enums\UserRole;
use App\Enums\UserStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('mobile', 20)->unique()->after('email');
            $table->string('avatar_path')->nullable()->after('password');
            $table->string('status', 30)->default(UserStatus::ACTIVE->value)->after('avatar_path');
            $table->string('active_role', 30)->default(UserRole::BUYER->value)->after('status');
            $table->timestamp('last_login_at')->nullable()->after('remember_token');
            $table->softDeletes();

            $table->index(['status', 'active_role']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['status', 'active_role']);
            $table->dropSoftDeletes();
            $table->dropColumn(['mobile', 'avatar_path', 'status', 'active_role', 'last_login_at']);
        });
    }
};
