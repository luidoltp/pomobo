<?php

namespace Database\Factories;

use App\Models\Account;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Transaction> */
class TransactionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'account_id' => Account::factory(),
            'type' => 'deposit',
            'amount_minor' => 1000,
            'note' => fake()->optional()->sentence(),
            'occurred_at' => now(),
            'created_by_user_id' => User::factory(),
            'source' => 'web',
        ];
    }
}
