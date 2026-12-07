<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PosOfflineDevice extends Model
{
    protected $fillable = ['cash_register_id', 'user_id', 'terminal_id', 'released_at'];

    protected $casts = ['released_at' => 'datetime'];
}
