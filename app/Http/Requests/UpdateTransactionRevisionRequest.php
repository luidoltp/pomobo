<?php

namespace App\Http\Requests;

use App\Models\Account;
use App\Models\Transaction;
use Illuminate\Foundation\Http\FormRequest;

class UpdateTransactionRevisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $account = $this->route('account');
        $transaction = $this->route('transaction');

        return $account instanceof Account
            && $transaction instanceof Transaction
            && $transaction->account_id === $account->getKey()
            && $this->user()?->can('transact', $account) === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'string', 'regex:/^(?=.*[1-9])(?:0|[1-9][0-9]*)(?:[,.][0-9]{1,2})?$/'],
            'note' => ['nullable', 'string', 'max:2000'],
            'lock_version' => ['required', 'integer', 'min:0'],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
