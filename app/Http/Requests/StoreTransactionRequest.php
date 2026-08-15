<?php

namespace App\Http\Requests;

use App\Models\Account;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $account = $this->route('account');

        return $account instanceof Account && $this->user()?->can('transact', $account) === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(['deposit', 'withdrawal'])],
            'amount' => ['required', 'string', 'regex:/^(?=.*[1-9])(?:0|[1-9][0-9]*)(?:[,.][0-9]{1,2})?$/'],
            'note' => ['nullable', 'string', 'max:2000'],
            'occurred_at' => ['nullable', 'date'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'type.required' => __('validation.custom.type.required'),
            'type.in' => __('validation.custom.type.in'),
            'amount.required' => __('validation.custom.amount.required'),
            'amount.string' => __('validation.custom.amount.regex'),
            'amount.regex' => __('validation.custom.amount.regex'),
            'note.string' => __('validation.custom.note.string'),
            'note.max' => __('validation.custom.note.max'),
            'occurred_at.date' => __('validation.custom.occurred_at.date'),
        ];
    }
}
