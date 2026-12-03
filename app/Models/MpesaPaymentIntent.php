<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MpesaPaymentIntent extends Model
{
    protected $fillable = [
        'tenant_id',
        'user_id',
        'sale_id',
        'reference',
        'payment_method_code',
        'channel',
        'shortcode',
        'amount',
        'status',
        'transaction_id',
        'payer_phone',
        'payer_name',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'expires_at' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }
}
