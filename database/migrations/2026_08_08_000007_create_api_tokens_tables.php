<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_tokens', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('token_hash', 64)->unique();
            $table->string('prefix', 20);
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('revoked_at')->nullable()->index();
            $table->timestamps();
        });
        Schema::create('api_token_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('api_token_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->string('access', 10);
            $table->unique(['api_token_id', 'account_id']);
        });
        Schema::create('api_idempotency', function (Blueprint $table) {
            $table->id();
            $table->foreignId('api_token_id')->constrained()->cascadeOnDelete();
            $table->string('idempotency_key', 191);
            $table->string('request_hash', 64);
            $table->unsignedBigInteger('transaction_id')->nullable();
            $table->json('response_body')->nullable();
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->timestamps();
            $table->unique(['api_token_id', 'idempotency_key'], 'api_idempotency_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_idempotency');
        Schema::dropIfExists('api_token_permissions');
        Schema::dropIfExists('api_tokens');
    }
};
