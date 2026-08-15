<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApiTokenPermission extends Model
{
    public $timestamps = false;

    protected $fillable = ['api_token_id', 'account_id', 'access'];
}
