<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AccountPermission;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\User;
use App\Services\AuditService;
use App\Services\BalanceService;
use App\Services\TransactionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\Expectation;
use Mockery\MockInterface;
use Tests\TestCase;

class TransactionRevisionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::query()->updateOrCreate(['key' => 'language'], ['value' => 'de']);
    }

    public function test_writer_can_correct_multiple_times_and_original_remains_reconstructable(): void
    {
        $writer = User::factory()->create(['display_name' => 'Mama']);
        $reader = User::factory()->create();
        $outsider = User::factory()->create();
        $account = Account::factory()->create();
        $this->grant($account, $writer, 'write');
        $this->grant($account, $reader, 'read');

        $transaction = app(TransactionService::class)->book(
            $account,
            'withdrawal',
            1500,
            'Kino ursprünglich',
            $writer,
            'web',
        );

        $this->actingAs($writer)->patch(route('transactions.update', [$account, $transaction]), [
            'amount' => '12,00',
            'note' => 'Kino korrigiert',
            'lock_version' => 0,
            'reason' => 'Preis war niedriger',
        ])->assertRedirect();

        $transaction->refresh();
        $this->assertSame(1500, $transaction->amount_minor);
        $this->assertSame('Kino ursprünglich', $transaction->note);
        $this->assertSame(1200, $transaction->effective_amount_minor);
        $this->assertSame('Kino korrigiert', $transaction->effective_note);
        $this->assertSame(1, $transaction->revision_count);
        $this->assertSame(-1200, app(BalanceService::class)->forAccount($account));

        $this->actingAs($writer)->patch(route('transactions.update', [$account, $transaction]), [
            'amount' => '10,00',
            'note' => 'Kino final',
            'lock_version' => 1,
        ])->assertRedirect();

        $transaction->refresh();
        $this->assertSame([1, 2], $transaction->revisions()->pluck('version')->all());
        $this->assertSame([1500, 1200], $transaction->revisions()->pluck('old_amount_minor')->all());
        $this->assertSame([1200, 1000], $transaction->revisions()->pluck('new_amount_minor')->all());
        $this->assertSame(-1000, app(BalanceService::class)->forAccount($account));

        $this->actingAs($reader)->get(route('transactions.show', [$account, $transaction]))
            ->assertOk()
            ->assertSee('Kino ursprünglich')
            ->assertSee('Kino final')
            ->assertSee('Mama')
            ->assertDontSee('Korrektur speichern');

        $this->actingAs($reader)->patch(route('transactions.update', [$account, $transaction]), [
            'amount' => '9,00',
            'lock_version' => 2,
        ])->assertForbidden();

        $this->actingAs($outsider)->get(route('transactions.show', [$account, $transaction]))->assertForbidden();
        $this->actingAs($outsider)->patch(route('transactions.update', [$account, $transaction]), [
            'amount' => '9,00',
            'lock_version' => 2,
        ])->assertForbidden();
    }

    public function test_writer_deletes_by_revision_and_journal_hides_original_content(): void
    {
        $writer = User::factory()->create(['display_name' => 'Papa']);
        $account = Account::factory()->create();
        $this->grant($account, $writer, 'write');
        $transaction = app(TransactionService::class)->book(
            $account,
            'deposit',
            2500,
            'Vertrauliche Originalnotiz',
            $writer,
            'web',
        );

        $this->actingAs($writer)->delete(route('transactions.destroy', [$account, $transaction]), [
            'lock_version' => 0,
            'reason' => 'Doppelt',
        ])->assertRedirect();

        $transaction->refresh();
        $this->assertFalse($transaction->trashed());
        $this->assertTrue($transaction->is_effectively_deleted);
        $this->assertSame(0, $transaction->effective_amount_minor);
        $this->assertSame(2500, $transaction->amount_minor);
        $this->assertSame(0, app(BalanceService::class)->forAccount($account));
        $this->assertDatabaseHas('transaction_revisions', [
            'transaction_id' => $transaction->id,
            'kind' => 'deletion',
            'actor_display_name' => 'Papa',
        ]);

        $this->actingAs($writer)->get(route('accounts.show', $account))
            ->assertOk()
            ->assertSee('gelöschte Buchung')
            ->assertDontSee('Vertrauliche Originalnotiz');

        $this->actingAs($writer)->get(route('transactions.show', [$account, $transaction]))
            ->assertOk()
            ->assertSee('Vertrauliche Originalnotiz')
            ->assertSee('Gelöscht')
            ->assertSee('Papa');
    }

    public function test_admin_direct_edit_replaces_basis_cleans_revisions_and_preserves_audit(): void
    {
        $admin = User::factory()->admin()->create(['display_name' => 'Admin']);
        $writer = User::factory()->create(['display_name' => 'Mama']);
        $account = Account::factory()->create();
        $this->grant($account, $writer, 'write');
        $transaction = app(TransactionService::class)->book($account, 'deposit', 1000, 'Alt', $writer, 'web');

        $this->actingAs($writer)->patch(route('transactions.update', [$account, $transaction]), [
            'amount' => '9,00',
            'note' => 'Erste Korrektur',
            'lock_version' => 0,
        ])->assertRedirect();
        $this->actingAs($writer)->patch(route('transactions.update', [$account, $transaction]), [
            'amount' => '8,00',
            'note' => 'Zweite Korrektur',
            'lock_version' => 1,
        ])->assertRedirect();

        $revisedAuditIds = AuditLog::query()
            ->where('event', 'transaction.revised')
            ->pluck('id')
            ->all();
        $this->assertCount(2, $revisedAuditIds);

        $payload = [
            'amount' => '7,50',
            'note' => 'Direkt geändert',
            'reason' => 'Beleg geprüft',
            'lock_version' => 2,
        ];

        $this->actingAs($writer)->patch(route('admin.transactions.direct-update', $transaction), $payload)
            ->assertForbidden();
        $this->actingAs($admin)->patch(route('admin.transactions.direct-update', $transaction), $payload)
            ->assertRedirect();

        $transaction->refresh();
        $this->assertSame(750, $transaction->amount_minor);
        $this->assertSame('Direkt geändert', $transaction->note);
        $this->assertSame(750, $transaction->effective_amount_minor);
        $this->assertSame('Direkt geändert', $transaction->effective_note);
        $this->assertSame(0, $transaction->revision_count);
        $this->assertFalse($transaction->is_effectively_deleted);
        $this->assertDatabaseCount('transaction_revisions', 0);
        $this->assertSame(750, app(BalanceService::class)->forAccount($account));

        $audit = AuditLog::query()->where('event', 'transaction.direct_updated')->firstOrFail();
        /** @var array{transaction_id: int, removed_revision_count: int, old: array{amount_minor: int, note: string}, new: array{amount_minor: int, note: string}, reason: string} $metadata */
        $metadata = $audit->getAttribute('metadata');
        $this->assertSame($admin->id, $audit->actor_user_id);
        $this->assertSame((string) $transaction->id, $audit->subject_id);
        $this->assertNotNull($audit->created_at);
        $this->assertSame($transaction->id, $metadata['transaction_id']);
        $this->assertSame(2, $metadata['removed_revision_count']);
        $this->assertSame(800, $metadata['old']['amount_minor']);
        $this->assertSame('Zweite Korrektur', $metadata['old']['note']);
        $this->assertSame(750, $metadata['new']['amount_minor']);
        $this->assertSame('Direkt geändert', $metadata['new']['note']);
        $this->assertSame('Beleg geprüft', $metadata['reason']);
        $this->assertSame($revisedAuditIds, AuditLog::query()->where('event', 'transaction.revised')->pluck('id')->all());

        $this->actingAs($writer)->get(route('accounts.show', $account))
            ->assertOk()
            ->assertSee('Direkt geändert')
            ->assertDontSee('korrigiert');
        $this->actingAs($writer)->get(route('transactions.show', [$account, $transaction]))
            ->assertOk()
            ->assertSee('Ursprünglicher Betrag')
            ->assertSee('€ 7,50')
            ->assertDontSee('Korrekturhistorie')
            ->assertDontSee('Erste Korrektur')
            ->assertDontSee('Zweite Korrektur');
    }

    public function test_admin_direct_edit_rolls_back_basis_cleanup_and_audit_together(): void
    {
        $admin = User::factory()->admin()->create();
        $writer = User::factory()->create();
        $account = Account::factory()->create();
        $this->grant($account, $writer, 'write');
        $transaction = app(TransactionService::class)->book($account, 'withdrawal', 1000, 'Original', $writer, 'web');

        $this->actingAs($writer)->patch(route('transactions.update', [$account, $transaction]), [
            'amount' => '9,00',
            'note' => 'Korrigiert',
            'lock_version' => 0,
        ])->assertRedirect();

        $auditCount = AuditLog::query()->count();
        /** @var MockInterface&AuditService $auditMock */
        $auditMock = $this->mock(AuditService::class);
        /** @var Expectation $auditExpectation */
        $auditExpectation = $auditMock->shouldReceive('record');
        $auditExpectation->andThrow(new \RuntimeException('Simulierter Audit-Fehler'));

        try {
            app(TransactionService::class)->directEdit(
                $transaction,
                $admin,
                750,
                'Darf nicht bleiben',
                'Rollback prüfen',
                1,
            );
            $this->fail('Die simulierte Ausnahme wurde nicht ausgelöst.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Simulierter Audit-Fehler', $exception->getMessage());
        }

        $transaction->refresh();
        $this->assertSame(1000, $transaction->amount_minor);
        $this->assertSame('Original', $transaction->note);
        $this->assertSame(900, $transaction->effective_amount_minor);
        $this->assertSame('Korrigiert', $transaction->effective_note);
        $this->assertSame(1, $transaction->revision_count);
        $this->assertDatabaseHas('transaction_revisions', [
            'transaction_id' => $transaction->id,
            'version' => 1,
        ]);
        $this->assertSame($auditCount, AuditLog::query()->count());
        $this->assertSame(-900, app(BalanceService::class)->forAccount($account));
    }

    public function test_admin_direct_edit_replaces_a_deletion_revision_with_an_active_basis(): void
    {
        $admin = User::factory()->admin()->create();
        $writer = User::factory()->create();
        $account = Account::factory()->create();
        $this->grant($account, $writer, 'write');
        $transaction = app(TransactionService::class)->book($account, 'deposit', 500, 'Alt', $writer, 'web');

        $this->actingAs($writer)->delete(route('transactions.destroy', [$account, $transaction]), [
            'lock_version' => 0,
            'reason' => 'Irrtum',
        ])->assertRedirect();
        $this->actingAs($admin)->get(route('transactions.show', [$account, $transaction]))
            ->assertOk()
            ->assertSee('Direkt bearbeiten');

        $this->actingAs($admin)->patch(route('admin.transactions.direct-update', $transaction), [
            'amount' => '3,00',
            'note' => 'Wieder aktiv',
            'reason' => 'Löschung war falsch',
            'lock_version' => 1,
        ])->assertRedirect();

        $transaction->refresh();
        $this->assertSame(300, $transaction->amount_minor);
        $this->assertSame(300, $transaction->effective_amount_minor);
        $this->assertSame('Wieder aktiv', $transaction->note);
        $this->assertSame('Wieder aktiv', $transaction->effective_note);
        $this->assertFalse($transaction->is_effectively_deleted);
        $this->assertSame(0, $transaction->revision_count);
        $this->assertDatabaseCount('transaction_revisions', 0);
        $this->assertSame(300, app(BalanceService::class)->forAccount($account));

        $audit = AuditLog::query()->where('event', 'transaction.direct_updated')->firstOrFail();
        /** @var array{removed_revision_count: int} $metadata */
        $metadata = $audit->getAttribute('metadata');
        $this->assertSame(1, $metadata['removed_revision_count']);
    }

    public function test_stale_revision_is_rejected_without_overwriting_the_winner(): void
    {
        $writer = User::factory()->create();
        $account = Account::factory()->create();
        $this->grant($account, $writer, 'write');
        $transaction = app(TransactionService::class)->book($account, 'deposit', 1000, null, $writer, 'web');

        $this->actingAs($writer)->patch(route('transactions.update', [$account, $transaction]), [
            'amount' => '9,00',
            'lock_version' => 0,
        ])->assertRedirect();

        $this->actingAs($writer)->patch(route('transactions.update', [$account, $transaction]), [
            'amount' => '8,00',
            'lock_version' => 0,
        ])->assertStatus(409);

        $transaction->refresh();
        $this->assertSame(900, $transaction->effective_amount_minor);
        $this->assertSame(1, $transaction->revision_count);
        $this->assertDatabaseCount('transaction_revisions', 1);
    }

    private function grant(Account $account, User $user, string $access): void
    {
        AccountPermission::query()->create([
            'account_id' => $account->id,
            'user_id' => $user->id,
            'access' => $access,
        ]);
    }
}
