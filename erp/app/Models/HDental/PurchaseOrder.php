<?php

namespace App\Models\HDental;

use App\Models\NsModel;
use App\Models\Provider;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Commande fournisseur (achat local ou import).
 */
class PurchaseOrder extends NsModel
{
    const STATUS_DRAFT = 'draft';

    const STATUS_ORDERED = 'ordered';

    const STATUS_PARTIALLY_RECEIVED = 'partially_received';

    const STATUS_RECEIVED = 'received';

    const STATUS_CANCELLED = 'cancelled';

    protected $table = 'hdental_purchase_orders';

    protected $guarded = [];

    protected $casts = [
        'order_date' => 'date:Y-m-d',
        'expected_date' => 'date:Y-m-d',
        'exchange_rate' => 'float',
        'transport_fees' => 'float',
        'customs_fees' => 'float',
        'transit_fees' => 'float',
        'other_fees' => 'float',
        'subtotal' => 'float',
        'total_fees' => 'float',
        'total' => 'float',
    ];

    public function items(): HasMany
    {
        return $this->hasMany( PurchaseOrderItem::class, 'purchase_order_id' )->orderBy( 'position' );
    }

    public function receptions(): HasMany
    {
        return $this->hasMany( Reception::class, 'purchase_order_id' )->orderBy( 'id' );
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo( Provider::class, 'provider_id' );
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo( User::class, 'author_id' );
    }
}
