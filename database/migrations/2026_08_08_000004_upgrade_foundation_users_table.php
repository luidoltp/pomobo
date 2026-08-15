<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('users', 'username')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 80)->nullable()->after('id');
            $table->string('display_name', 120)->nullable()->after('username');
            $table->boolean('is_admin')->default(false)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamp('last_login_at')->nullable();
        });

        $used = [];
        foreach (DB::table('users')->orderBy('id')->get(['id', 'name', 'email']) as $legacyUser) {
            $base = Str::lower(Str::ascii((string) ($legacyUser->name ?: Str::before($legacyUser->email, '@'))));
            $base = preg_replace('/[^a-z0-9_-]+/', '_', $base) ?: 'user';
            $username = mb_substr($base, 0, 70);
            $suffix = 1;

            while (isset($used[$username])) {
                $username = mb_substr($base, 0, 65).'_'.$suffix++;
            }

            $used[$username] = true;
            DB::table('users')->where('id', $legacyUser->id)->update([
                'username' => $username,
                'display_name' => $legacyUser->name ?: $username,
            ]);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 80)->nullable(false)->change();
            $table->string('display_name', 120)->nullable(false)->change();
            $table->string('email')->nullable()->change();
            $table->unique('username');
            $table->dropColumn(['name', 'email_verified_at', 'remember_token']);
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'name')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->string('name')->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->rememberToken();
        });

        DB::table('users')->update(['name' => DB::raw('display_name')]);
    }
};
