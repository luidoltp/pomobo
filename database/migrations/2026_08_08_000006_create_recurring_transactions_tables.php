<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recurring_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->string('type', 12);
            $table->unsignedBigInteger('amount_minor');
            $table->text('note')->nullable();
            $table->string('frequency', 10);
            $table->unsignedInteger('interval')->default(1);
            $table->unsignedTinyInteger('weekday')->nullable();
            $table->unsignedTinyInteger('month_day')->nullable();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->date('next_run_on')->index();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('recurring_transaction_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recurring_transaction_id')->constrained()->cascadeOnDelete();
            $table->date('scheduled_for');
            $table->foreignId('transaction_id')->nullable()->constrained()->nullOnDelete();
            $table->text('failure')->nullable();
            $table->timestamps();
            $table->unique(['recurring_transaction_id', 'scheduled_for'], 'recurring_run_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recurring_transaction_runs');
        Schema::dropIfExists('recurring_transactions');
    }
};
