<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Soft deletes on users.
     *
     * Unique email/username strategy (MySQL-safe):
     * Soft-deleted rows keep the unique indexes. On soft delete, User model
     * rewrites email/username to free the unique key (suffix `__deleted_{id}`).
     * On restore, the original values are restored from the suffix pattern.
     * App validation should still use Rule::unique(...)->whereNull('deleted_at')
     * when creating/updating active users.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};
