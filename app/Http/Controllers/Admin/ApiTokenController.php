<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\ApiToken;
use App\Models\User;
use App\Services\ApiTokenService;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ApiTokenController extends Controller
{
    public function index(): View
    {
        return view('admin.api-tokens.index', [
            'tokens' => ApiToken::query()->orderByDesc('id')->get(),
            'accounts' => Account::query()->where('is_archived', false)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, ApiTokenService $service, AuditService $audit): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'permissions' => ['array'],
            'permissions.*' => [Rule::in(['none', 'read', 'write'])],
        ]);
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        [$token, $plain] = $service->issue($data['name'], $user, $data['permissions'] ?? []);
        $audit->record('api_token.created', $user, $token, ['prefix' => $token->prefix]);

        return back()->with('status', __('ui.tokens.created'))->with('plain_api_token', $plain);
    }

    public function revoke(Request $request, ApiToken $apiToken, AuditService $audit): RedirectResponse
    {
        $apiToken->update(['revoked_at' => now()]);
        $audit->record('api_token.revoked', $request->user(), $apiToken, ['prefix' => $apiToken->prefix]);

        return back()->with('status', __('ui.tokens.revoked_status'));
    }
}
