<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->string('currency', 3)->default('EUR');
            $table->boolean('is_archived')->default(false)->index();
            $table->timestamps();
        });

        Schema::create('account_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('access', 10);
            $table->timestamps();
            $table->unique(['account_id', 'user_id']);
            $table->index(['user_id', 'access']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_permissions');
        Schema::dropIfExists('accounts');
    }
};
