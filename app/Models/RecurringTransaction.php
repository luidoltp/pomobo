<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $amount_minor
 * @property int $interval
 * @property int|null $month_day
 * @property string $frequency
 * @property string $type
 * @property string|null $note
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $next_run_on
 * @property CarbonImmutable|null $ends_on
 * @property bool $is_active
 */
class RecurringTransaction extends Model
{
    protected $fillable = [
        'account_id', 'type', 'amount_minor', 'note', 'frequency', 'interval',
        'weekday', 'month_day', 'starts_on', 'ends_on', 'next_run_on', 'is_active',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer', 'interval' => 'integer', 'weekday' => 'integer',
            'month_day' => 'integer', 'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date', 'next_run_on' => 'immutable_date', 'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /** @return HasMany<RecurringTransactionRun, $this> */
    public function runs(): HasMany
    {
        return $this->hasMany(RecurringTransactionRun::class);
    }
}
