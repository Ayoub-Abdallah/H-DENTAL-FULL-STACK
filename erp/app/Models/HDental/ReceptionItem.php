<?php

namespace App\Models\HDental;

use App\Models\NsModel;
use App\Models\Product;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReceptionItem extends NsModel
{
    protected $table = 'hdental_reception_items';

    protected $guarded = [];

    protected $casts = [
        'quantity' => 'float',
        'unit_cost' => 'float',
        'expiration_date' => 'date:Y-m-d',
    ];

    public function reception(): BelongsTo
    {
        return $this->belongsTo( Reception::class, 'reception_id' );
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo( Product::class, 'product_id' );
    }

    public function purchaseOrderItem(): BelongsTo
    {
        return $this->belongsTo( PurchaseOrderItem::class, 'purchase_order_item_id' );
    }
}
