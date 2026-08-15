<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $table): void {
            $table->unsignedInteger('transaction_lock_after_days')->nullable()->after('is_archived');
        });

        Schema::table('transactions', function (Blueprint $table): void {
            $table->string('lock_state', 24)->nullable()->index()->after('is_effectively_deleted');
            $table->timestamp('locked_at')->nullable()->after('lock_state');
            $table->foreignId('locked_by_user_id')->nullable()->after('locked_at')
                ->constrained('users')->nullOnDelete();
            $table->index(['account_id', 'deleted_at', 'created_at'], 'transactions_recent_index');
        });

        Schema::table('transaction_revisions', function (Blueprint $table): void {
            $table->index(['transaction_id', 'created_at'], 'transaction_revisions_recent_index');
        });
    }

    public function down(): void
    {
        Schema::table('transaction_revisions', function (Blueprint $table): void {
            $table->dropIndex('transaction_revisions_recent_index');
        });
        Schema::table('transactions', function (Blueprint $table): void {
            $table->dropForeign(['locked_by_user_id']);
            $table->dropIndex(['lock_state']);
            $table->dropIndex('transactions_recent_index');
            $table->dropColumn(['lock_state', 'locked_at', 'locked_by_user_id']);
        });

        Schema::table('accounts', function (Blueprint $table): void {
            $table->dropColumn('transaction_lock_after_days');
        });
    }
};
