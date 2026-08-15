<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 80)->primary();
            $table->text('value');
            $table->timestamps();
        });
        $now = now();
        DB::table('settings')->insert([
            ['key' => 'application_name', 'value' => 'Pomobo', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'default_currency', 'value' => 'EUR', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'timezone', 'value' => 'Europe/Vienna', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'persistent_login_days', 'value' => '180', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'transactions_per_page', 'value' => '25', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'language', 'value' => 'en', 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
