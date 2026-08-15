<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->string('type', 12);
            $table->unsignedBigInteger('amount_minor');
            $table->text('note')->nullable();
            $table->timestamp('occurred_at')->index();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('created_by_api_token_id')->nullable();
            $table->string('source', 12);
            $table->string('external_reference', 191)->nullable();
            $table->foreignId('reverses_transaction_id')->nullable()->constrained('transactions')->restrictOnDelete();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['account_id', 'occurred_at']);
            $table->index(['account_id', 'type']);
            $table->unique(['account_id', 'source', 'external_reference']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
