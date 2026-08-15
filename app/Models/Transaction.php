<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\TransactionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $amount_minor
 * @property int $effective_amount_minor
 * @property int $lock_version
 * @property int $revision_count
 * @property bool $is_effectively_deleted
 * @property CarbonImmutable $occurred_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable|null $locked_at
 */
class Transaction extends Model
{
    /** @use HasFactory<TransactionFactory> */
    use HasFactory, SoftDeletes;

    public const LOCK_AUTOMATIC = 'automatic';

    public const LOCK_ADMIN = 'admin';

    public const LOCK_ADMIN_UNLOCKED = 'admin_unlocked';

    protected $fillable = [
        'account_id', 'type', 'amount_minor', 'effective_amount_minor', 'note',
        'effective_note', 'lock_version', 'revision_count', 'is_effectively_deleted',
        'occurred_at', 'created_by_user_id', 'created_by_api_token_id', 'source',
        'external_reference', 'reverses_transaction_id',
    ];

    protected static function booted(): void
    {
        static::creating(function (Transaction $transaction): void {
            if (! array_key_exists('effective_amount_minor', $transaction->getAttributes())) {
                $transaction->effective_amount_minor = $transaction->amount_minor;
            }

            if (! array_key_exists('effective_note', $transaction->getAttributes())) {
                $transaction->effective_note = $transaction->note;
            }
        });
    }

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'effective_amount_minor' => 'integer',
            'lock_version' => 'integer',
            'revision_count' => 'integer',
            'is_effectively_deleted' => 'boolean',
            'occurred_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'locked_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function lockedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'locked_by_user_id');
    }

    /** @return BelongsTo<Transaction, $this> */
    public function reversedTransaction(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reverses_transaction_id');
    }

    /** @return HasMany<TransactionRevision, $this> */
    public function revisions(): HasMany
    {
        return $this->hasMany(TransactionRevision::class)->orderBy('version');
    }

    public function effectiveAmountMinor(): int
    {
        return $this->effective_amount_minor;
    }

    public function effectiveNote(): ?string
    {
        return $this->effective_note;
    }

    public function isLocked(): bool
    {
        return in_array($this->lock_state, [self::LOCK_AUTOMATIC, self::LOCK_ADMIN], true);
    }

    public function isAutomaticallyLocked(): bool
    {
        return $this->lock_state === self::LOCK_AUTOMATIC;
    }

    public function hasAdminUnlockOverride(): bool
    {
        return $this->lock_state === self::LOCK_ADMIN_UNLOCKED;
    }

    public function creatorLabel(): string
    {
        if ($this->source === 'recurring') {
            return __('ui.common.automatic');
        }

        $creator = $this->creator;

        if ($creator instanceof User) {
            return $creator->display_name;
        }

        return match ($this->source) {
            'api' => 'API',
            'admin' => __('ui.common.administration'),
            default => __('ui.common.unknown'),
        };
    }
}
