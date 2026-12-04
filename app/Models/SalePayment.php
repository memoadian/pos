<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SalePayment extends Model
{
    public $timestamps = false;

    protected $fillable = ['method', 'amount'];

    protected $casts = ['amount' => 'decimal:2'];
}
