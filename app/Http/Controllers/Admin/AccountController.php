<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAccountRequest;
use App\Models\Account;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class AccountController extends Controller
{
    public function index(): View
    {
        return view('admin.accounts.index', [
            'accounts' => Account::query()->orderBy('is_archived')->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.accounts.create');
    }

    public function store(StoreAccountRequest $request, AuditService $audit): RedirectResponse
    {
        $account = Account::query()->create($request->validated());
        $audit->record('account.created', $request->user(), $account, ['name' => $account->name]);

        return redirect()->route('admin.accounts.edit', $account)->with('status', __('ui.accounts.created'));
    }

    public function edit(Account $account): View
    {
        return view('admin.accounts.edit', [
            'account' => $account->load('permissions'),
            'users' => User::query()->where('is_active', true)->orderBy('display_name')->get(),
        ]);
    }

    public function update(StoreAccountRequest $request, Account $account, AuditService $audit): RedirectResponse
    {
        $account->update($request->validated());
        $audit->record('account.updated', $request->user(), $account, ['name' => $account->name]);

        return back()->with('status', __('ui.accounts.updated'));
    }

    public function archive(Account $account, AuditService $audit): RedirectResponse
    {
        $account->update(['is_archived' => true]);
        $audit->record('account.archived', request()->user(), $account);

        return back()->with('status', __('ui.accounts.archived_status'));
    }
}
