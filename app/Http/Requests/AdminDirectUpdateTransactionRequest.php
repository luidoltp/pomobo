<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class AdminDirectUpdateTransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->is_admin;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'string', 'regex:/^(?=.*[1-9])(?:0|[1-9][0-9]*)(?:[,.][0-9]{1,2})?$/'],
            'note' => ['nullable', 'string', 'max:2000'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'lock_version' => ['required', 'integer', 'min:0'],
        ];
    }
}
