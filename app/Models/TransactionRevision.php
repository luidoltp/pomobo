<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $old_amount_minor
 * @property int $new_amount_minor
 * @property CarbonImmutable $created_at
 */
class TransactionRevision extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'transaction_id', 'version', 'kind', 'old_amount_minor', 'new_amount_minor',
        'old_note', 'new_note', 'actor_user_id', 'actor_display_name', 'reason',
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'old_amount_minor' => 'integer',
            'new_amount_minor' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Transaction, $this> */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
