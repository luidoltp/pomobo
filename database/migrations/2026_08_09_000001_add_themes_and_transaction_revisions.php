<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('theme', 32)->default('pomobo-turquoise')->after('last_login_at');
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->unsignedBigInteger('effective_amount_minor')->default(0)->after('amount_minor');
            $table->text('effective_note')->nullable()->after('note');
            $table->unsignedInteger('lock_version')->default(0)->after('effective_note');
            $table->unsignedInteger('revision_count')->default(0)->after('lock_version');
            $table->boolean('is_effectively_deleted')->default(false)->index()->after('revision_count');
        });

        DB::table('transactions')->update([
            'effective_amount_minor' => DB::raw('amount_minor'),
            'effective_note' => DB::raw('note'),
        ]);

        Schema::create('transaction_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('kind', 16);
            $table->unsignedBigInteger('old_amount_minor');
            $table->unsignedBigInteger('new_amount_minor');
            $table->text('old_note')->nullable();
            $table->text('new_note')->nullable();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_display_name', 120);
            $table->text('reason')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['transaction_id', 'version']);
            $table->index(['transaction_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transaction_revisions');

        Schema::table('transactions', function (Blueprint $table) {
            $table->dropIndex(['is_effectively_deleted']);
            $table->dropColumn([
                'effective_amount_minor', 'effective_note', 'lock_version',
                'revision_count', 'is_effectively_deleted',
            ]);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('theme');
        });
    }
};
