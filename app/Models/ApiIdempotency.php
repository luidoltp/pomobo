<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApiIdempotency extends Model
{
    protected $table = 'api_idempotency';

    protected $fillable = ['api_token_id', 'idempotency_key', 'request_hash', 'transaction_id', 'response_body', 'response_status'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['response_body' => 'array'];
    }
}
