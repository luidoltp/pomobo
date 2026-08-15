<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('color_profiles', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 80)->unique();
            $table->string('name', 80);
            $table->string('primary_color', 7);
            $table->string('primary_hover_color', 7);
            $table->string('accent_color', 7);
            $table->string('background_color', 7);
            $table->string('surface_color', 7);
            $table->string('text_color', 7);
            $table->string('border_color', 7);
            $table->string('positive_color', 7);
            $table->string('focus_color', 7);
            $table->boolean('is_system')->default(false);
            $table->timestamps();
        });

        $now = now();
        DB::table('color_profiles')->insert([
            $this->profile('blue', 'Blau', '#075985', '#0C4A6E', '#B45309', '#F1F7FB', '#FFFFFF', '#102A43', '#BFD4E1', '#287A45', '#9A3412', true, $now),
            $this->profile('pomobo-turquoise', 'Pomobo Türkis', '#006F73', '#00535B', '#B45309', '#F2F8F7', '#FFFFFF', '#102A36', '#B8D4D2', '#267A3D', '#E07000', false, $now),
            $this->profile('classic', 'Klassisch', '#176B43', '#0E5031', '#A05F00', '#F3F7F4', '#FFFFFF', '#17211B', '#C9D8CF', '#176B43', '#9A3412', false, $now),
            $this->profile('purple', 'Lila', '#6D28D9', '#4C1D95', '#A84B09', '#F8F5FC', '#FFFFFF', '#2E1F3D', '#D4C7E9', '#287A45', '#C2410C', false, $now),
        ]);

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('color_profile_id')->nullable()->after('theme')
                ->constrained('color_profiles')->nullOnDelete();
        });

        foreach (DB::table('color_profiles')->pluck('id', 'slug') as $slug => $id) {
            DB::table('users')->where('theme', $slug)->update(['color_profile_id' => $id]);
        }

        $blueId = DB::table('color_profiles')->where('slug', 'blue')->value('id');
        DB::table('users')->whereNull('color_profile_id')->update(['color_profile_id' => $blueId, 'theme' => 'blue']);

        Schema::create('user_account_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->timestamps();
            $table->unique(['user_id', 'account_id']);
            $table->index(['user_id', 'position']);
        });

        $users = DB::table('users')->orderBy('id')->pluck('id');
        foreach ($users as $userId) {
            $accountIds = DB::table('accounts')
                ->when(! DB::table('users')->where('id', $userId)->value('is_admin'), function ($query) use ($userId) {
                    $query->whereIn('id', DB::table('account_permissions')->where('user_id', $userId)->pluck('account_id'));
                })
                ->orderBy('is_archived')->orderBy('name')->pluck('id');
            foreach ($accountIds as $position => $accountId) {
                DB::table('user_account_preferences')->insert([
                    'user_id' => $userId, 'account_id' => $accountId, 'position' => $position,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('user_account_preferences');
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('color_profile_id');
        });
        Schema::dropIfExists('color_profiles');
    }

    /** @return array<string, mixed> */
    private function profile(
        string $slug,
        string $name,
        string $primary,
        string $hover,
        string $accent,
        string $background,
        string $surface,
        string $text,
        string $border,
        string $positive,
        string $focus,
        bool $system,
        mixed $now,
    ): array {
        return [
            'slug' => $slug, 'name' => $name, 'primary_color' => $primary,
            'primary_hover_color' => $hover, 'accent_color' => $accent,
            'background_color' => $background, 'surface_color' => $surface,
            'text_color' => $text, 'border_color' => $border,
            'positive_color' => $positive, 'focus_color' => $focus,
            'is_system' => $system, 'created_at' => $now, 'updated_at' => $now,
        ];
    }
};
