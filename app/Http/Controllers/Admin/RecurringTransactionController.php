<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreRecurringTransactionRequest;
use App\Models\Account;
use App\Models\RecurringTransaction;
use App\Models\User;
use App\Services\AccountOrderService;
use App\Services\AuditService;
use App\Services\MoneyParser;
use App\Services\NextRecurringOccurrenceCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class RecurringTransactionController extends Controller
{
    public function index(NextRecurringOccurrenceCalculator $occurrences): View
    {
        $rules = RecurringTransaction::query()->with('account')->orderBy('next_run_on')->get();
        $now = CarbonImmutable::now(config('pomobo.timezone'));

        return view('admin.recurring.index', [
            'rules' => $rules,
            'nextOccurrences' => $rules->mapWithKeys(
                fn (RecurringTransaction $rule): array => [$rule->getKey() => $occurrences->after($rule, $now)],
            ),
        ]);
    }

    public function create(AccountOrderService $accountOrder): View
    {
        return view('admin.recurring.form', [
            'rule' => new RecurringTransaction([
                'type' => 'withdrawal', 'frequency' => 'weekly', 'interval' => 1, 'is_active' => true,
            ]),
            'accounts' => $this->accounts($accountOrder),
            'title' => __('ui.recurring.new'),
        ]);
    }

    public function edit(RecurringTransaction $recurring, AccountOrderService $accountOrder): View
    {
        return view('admin.recurring.form', [
            'rule' => $recurring,
            'accounts' => $this->accounts($accountOrder),
            'title' => __('ui.recurring.edit'),
        ]);
    }

    public function store(
        StoreRecurringTransactionRequest $request,
        MoneyParser $money,
        AuditService $audit,
        NextRecurringOccurrenceCalculator $occurrences,
    ): RedirectResponse {
        $data = $request->validated();
        $data['amount_minor'] = $money->parseToMinor($data['amount']);
        unset($data['amount']);
        $rule = new RecurringTransaction($data);
        $rule->next_run_on = $occurrences->first($rule);
        $rule->save();
        $audit->record('recurring.created', $request->user(), $rule, ['account_id' => $rule->account_id]);

        return redirect()->route('admin.recurring.index')->with('status', __('ui.recurring.created'));
    }

    public function update(
        StoreRecurringTransactionRequest $request,
        RecurringTransaction $recurring,
        MoneyParser $money,
        AuditService $audit,
        NextRecurringOccurrenceCalculator $occurrences,
    ): RedirectResponse {
        $data = $request->validated();
        $data['amount_minor'] = $money->parseToMinor($data['amount']);
        unset($data['amount']);

        $scheduleChanged = $recurring->frequency !== $data['frequency']
            || $recurring->interval !== (int) $data['interval']
            || $recurring->weekday !== (isset($data['weekday']) ? (int) $data['weekday'] : null)
            || $recurring->month_day !== (isset($data['month_day']) ? (int) $data['month_day'] : null)
            || $recurring->starts_on->toDateString() !== $data['starts_on'];

        if ($scheduleChanged) {
            $candidate = new RecurringTransaction([...$recurring->getAttributes(), ...$data]);
            $data['next_run_on'] = $occurrences->first($candidate);
        }

        $recurring->update($data);
        $audit->record('recurring.updated', $request->user(), $recurring, ['account_id' => $recurring->account_id]);

        return redirect()->route('admin.recurring.index')->with('status', __('ui.recurring.updated'));
    }

    public function toggle(RecurringTransaction $recurring, AuditService $audit): RedirectResponse
    {
        $recurring->update(['is_active' => ! $recurring->is_active]);
        $audit->record('recurring.toggled', request()->user(), $recurring, ['is_active' => $recurring->is_active]);

        return back()->with('status', __('ui.recurring.toggled'));
    }

    public function destroy(RecurringTransaction $recurring, AuditService $audit): RedirectResponse
    {
        $metadata = [
            'rule_id' => $recurring->getKey(),
            'account_id' => $recurring->account_id,
            'amount_minor' => $recurring->amount_minor,
            'type' => $recurring->type,
            'frequency' => $recurring->frequency,
            'interval' => $recurring->interval,
            'next_run_on' => $recurring->next_run_on->toDateString(),
        ];
        $audit->record('recurring.deleted', request()->user(), $recurring, $metadata);
        $recurring->delete();

        return redirect()->route('admin.recurring.index')->with('status', __('ui.recurring.deleted'));
    }

    /** @return Collection<int, Account> */
    private function accounts(AccountOrderService $accountOrder): Collection
    {
        $user = request()->user();
        abort_unless($user instanceof User, 403);

        return new Collection($accountOrder->accessible($user)->where('is_archived', false)->values()->all());
    }
}
