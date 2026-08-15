<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AccountPermission;
use App\Models\Transaction;
use App\Models\User;
use App\Services\BalanceService;
use App\Services\TransactionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransactionJournalTest extends TestCase
{
    use RefreshDatabase;

    public function test_integer_journal_calculates_cent_exact_negative_balance(): void
    {
        $user = User::factory()->create();
        $account = Account::factory()->create();
        $service = app(TransactionService::class);

        $service->book($account, 'deposit', 1001, 'Start', $user, 'web');
        $service->book($account, 'withdrawal', 1502, 'Kauf', $user, 'web');

        $this->assertSame(-501, app(BalanceService::class)->forAccount($account));
        $this->assertDatabaseCount('transactions', 2);
    }

    public function test_writer_can_book_but_reader_and_unrelated_user_cannot(): void
    {
        $writer = User::factory()->create();
        $reader = User::factory()->create();
        $other = User::factory()->create();
        $account = Account::factory()->create();

        AccountPermission::query()->create(['account_id' => $account->id, 'user_id' => $writer->id, 'access' => 'write']);
        AccountPermission::query()->create(['account_id' => $account->id, 'user_id' => $reader->id, 'access' => 'read']);

        $payload = ['type' => 'deposit', 'amount' => '12,34', 'note' => 'Taschengeld'];

        $this->actingAs($writer)->post(route('transactions.store', $account), $payload)->assertRedirect();
        $this->actingAs($reader)->post(route('transactions.store', $account), $payload)->assertForbidden();
        $this->actingAs($other)->post(route('transactions.store', $account), $payload)->assertForbidden();

        $this->assertDatabaseHas('transactions', ['amount_minor' => 1234, 'note' => 'Taschengeld']);
        $this->assertSame(1234, app(BalanceService::class)->forAccount($account));
    }

    public function test_history_filters_note_and_type(): void
    {
        $reader = User::factory()->create();
        $account = Account::factory()->create();
        AccountPermission::query()->create(['account_id' => $account->id, 'user_id' => $reader->id, 'access' => 'read']);
        Transaction::factory()->create(['account_id' => $account->id, 'type' => 'deposit', 'note' => 'Taschengeld']);
        Transaction::factory()->create(['account_id' => $account->id, 'type' => 'withdrawal', 'note' => 'Eis']);

        $this->actingAs($reader)->get(route('accounts.show', [
            'account' => $account,
            'type' => 'withdrawal',
            'note' => 'Eis',
        ]))->assertOk()->assertSee('Eis')->assertDontSee('Taschengeld');
    }

    public function test_admin_counter_booking_and_direct_delete_are_audited(): void
    {
        $admin = User::factory()->admin()->create();
        $account = Account::factory()->create();
        $original = app(TransactionService::class)->book($account, 'deposit', 500, 'Fehler', $admin, 'admin');

        $this->actingAs($admin)->post(route('admin.transactions.reverse', $original), [
            'reason' => 'Falscher Betrag',
        ])->assertRedirect();

        $this->assertSame(0, app(BalanceService::class)->forAccount($account));
        $this->assertDatabaseHas('transactions', ['reverses_transaction_id' => $original->id, 'type' => 'withdrawal']);

        $this->actingAs($admin)->delete(route('admin.transactions.destroy', $original), [
            'reason' => 'Doppelt erfasst',
        ])->assertRedirect();

        $this->assertSoftDeleted('transactions', ['id' => $original->id]);
        $this->assertSame(-500, app(BalanceService::class)->forAccount($account));
        $this->assertDatabaseHas('audit_logs', ['event' => 'transaction.direct_deleted']);
    }

    public function test_archived_account_rejects_new_booking(): void
    {
        $writer = User::factory()->create();
        $account = Account::factory()->archived()->create();
        AccountPermission::query()->create(['account_id' => $account->id, 'user_id' => $writer->id, 'access' => 'write']);

        $this->actingAs($writer)->post(route('transactions.store', $account), [
            'type' => 'deposit',
            'amount' => '1,00',
        ])->assertForbidden();
    }

    public function test_booking_page_authorization_and_validation_are_fully_german(): void
    {
        $writer = User::factory()->create(['locale' => 'de']);
        $reader = User::factory()->create();
        $other = User::factory()->create();
        $admin = User::factory()->admin()->create(['locale' => 'de']);
        $account = Account::factory()->create(['name' => 'John']);
        AccountPermission::query()->create(['account_id' => $account->id, 'user_id' => $writer->id, 'access' => 'write']);
        AccountPermission::query()->create(['account_id' => $account->id, 'user_id' => $reader->id, 'access' => 'read']);

        $this->actingAs($writer)->get(route('transactions.create', $account))
            ->assertOk()
            ->assertSee('Zurück zu John')
            ->assertSee('Neuer Kontostand nach Buchung:')
            ->assertSee('—');
        $this->actingAs($admin)->get(route('transactions.create', $account))->assertOk();
        $this->actingAs($reader)->get(route('transactions.create', $account))->assertForbidden();
        $this->actingAs($other)->get(route('transactions.create', $account))->assertForbidden();

        $this->actingAs($writer)->from(route('transactions.create', $account))->post(route('transactions.store', $account), [
            'type' => 'withdrawal',
            'amount' => 'abc',
        ])->assertRedirect(route('transactions.create', $account))
            ->assertInvalid(['amount' => 'Der Betrag hat ein ungültiges Format.']);

        $this->actingAs($writer)->post(route('transactions.store', $account), [
            'type' => 'withdrawal',
        ])->assertInvalid(['amount' => 'Der Betrag ist erforderlich.']);

        $this->actingAs($writer)->post(route('transactions.store', $account), [
            'type' => 'unbekannt',
            'amount' => '1,00',
            'note' => ['keine', 'Zeichenkette'],
        ])->assertInvalid([
            'type' => 'Der Buchungstyp ist ungültig.',
            'note' => 'Die Notiz hat ein ungültiges Format.',
        ]);

        $this->actingAs($writer)->post(route('transactions.store', $account), [
            'type' => 'deposit',
            'amount' => '1,00',
            'note' => str_repeat('x', 2001),
        ])->assertInvalid(['note' => 'Die Notiz darf höchstens 2000 Zeichen lang sein.']);
    }

    public function test_booking_validation_is_fully_english(): void
    {
        $writer = User::factory()->create(['locale' => 'en']);
        $account = Account::factory()->create();
        AccountPermission::query()->create([
            'account_id' => $account->id, 'user_id' => $writer->id, 'access' => 'write',
        ]);

        $this->actingAs($writer)->post(route('transactions.store', $account), [
            'type' => 'withdrawal',
        ])->assertInvalid(['amount' => 'The amount is required.']);

        $this->actingAs($writer)->post(route('transactions.store', $account), [
            'type' => 'unknown',
            'amount' => 'abc',
            'note' => ['not', 'text'],
        ])->assertInvalid([
            'type' => 'The transaction type is invalid.',
            'amount' => 'The amount format is invalid.',
            'note' => 'The note format is invalid.',
        ]);
    }
}
