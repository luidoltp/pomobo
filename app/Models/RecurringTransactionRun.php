<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RecurringTransactionRun extends Model
{
    protected $fillable = ['recurring_transaction_id', 'scheduled_for', 'transaction_id', 'failure'];

    protected function casts(): array
    {
        return ['scheduled_for' => 'immutable_date'];
    }

    /** @return BelongsTo<RecurringTransaction, $this> */
    public function recurringTransaction(): BelongsTo
    {
        return $this->belongsTo(RecurringTransaction::class);
    }
}
