<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('password')->nullable()->change();
            $table->string('status', 20)->default('active')->after('password'); // active | pending | disabled
            $table->string('google_id')->nullable()->unique()->after('status');
            $table->string('avatar_url')->nullable()->after('google_id');
            $table->timestamp('approved_at')->nullable()->after('avatar_url');
            $table->timestamp('last_login_at')->nullable()->after('approved_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['google_id']);
            $table->dropColumn(['status', 'google_id', 'avatar_url', 'approved_at', 'last_login_at']);
        });
    }
};
