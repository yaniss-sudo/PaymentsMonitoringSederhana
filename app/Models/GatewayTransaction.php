<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GatewayTransaction extends Model
{
    protected $fillable = [
        'trx_id',
        'order_code',
        'customer_name',
        'package_name',
        'amount',
        'status',
        'proof_path',
        'proof_hash',
        'proof_uploaded_at',
        'notes',
        'callback_url',
        'paid_at',
    ];

    protected $casts = [
        'amount'            => 'integer',
        'proof_uploaded_at' => 'datetime',
        'paid_at'           => 'datetime',
    ];
}
