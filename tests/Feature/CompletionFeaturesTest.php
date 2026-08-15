<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompletionFeaturesTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_updates_settings_and_action_is_audited(): void
    {
        $admin = User::factory()->admin()->create();
        $payload = [
            'application_name' => 'Pomobo Familie', 'default_currency' => 'EUR',
            'timezone' => 'Europe/Berlin', 'persistent_login_days' => 90,
            'transactions_per_page' => 50, 'language' => 'de',
        ];

        $this->actingAs($admin)->put(route('admin.settings.update'), $payload)->assertRedirect();
        $this->assertSame('Europe/Berlin', Setting::query()->findOrFail('timezone')->value);
        $this->assertDatabaseHas('audit_logs', ['event' => 'settings.updated']);

        $normal = User::factory()->create();
        $this->actingAs($normal)->put(route('admin.settings.update'), $payload)->assertForbidden();
    }

    public function test_csv_export_streams_active_transactions_for_admin(): void
    {
        $admin = User::factory()->admin()->create();
        $account = Account::factory()->create(['currency' => 'EUR']);
        Transaction::factory()->create(['account_id' => $account->id, 'amount_minor' => 1234, 'note' => 'Taschengeld']);
        Transaction::factory()->create(['account_id' => $account->id, 'note' => 'Deleted', 'deleted_at' => now()]);

        $response = $this->actingAs($admin)->get(route('admin.accounts.csv', $account));
        $response->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $content = $response->streamedContent();
        $this->assertStringContainsString('12,34', $content);
        $this->assertStringContainsString('Taschengeld', $content);
        $this->assertStringNotContainsString('Deleted', $content);
    }

    public function test_audit_is_admin_only_and_pwa_assets_are_local(): void
    {
        $admin = User::factory()->admin()->create();
        $normal = User::factory()->create();
        AuditLog::query()->create(['event' => 'test.event']);

        $this->actingAs($admin)->get(route('admin.audit.index'))->assertOk()->assertSee('test.event');
        $this->actingAs($normal)->get(route('admin.audit.index'))->assertForbidden();
        $manifest = $this->actingAs($admin)->get(route('manifest'));
        $manifest->assertOk()->assertJsonPath('name', 'Pomobo');
        $cacheControl = (string) $manifest->headers->get('cache-control');
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertFileExists(public_path('service-worker.js'));
        $this->assertFileExists(public_path('pomobo-assets/icons/icon-192.png'));
        $this->assertFileExists(public_path('pomobo-assets/icons/icon-512.png'));
    }
}
