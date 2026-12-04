<?php

namespace App\Models\HDental;

use App\Models\Customer;
use App\Models\NsModel;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Bon de retour / avoir enregistré sur une vente.
 *
 * @property array<int, array<string, mixed>> $lines
 */
class SaleReturn extends NsModel
{
    protected $table = 'hdental_returns';

    protected $guarded = [];

    protected $casts = [
        'lines' => 'array',
        'returned_value' => 'float',
        'refunded_amount' => 'float',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo( Order::class, 'order_id' );
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo( Customer::class, 'customer_id' );
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo( User::class, 'author_id' );
    }
}
