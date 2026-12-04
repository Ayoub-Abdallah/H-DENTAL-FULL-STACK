<?php

namespace App\Models\HDental;

use App\Models\NsModel;
use App\Models\Product;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseOrderItem extends NsModel
{
    protected $table = 'hdental_purchase_order_items';

    protected $guarded = [];

    protected $casts = [
        'quantity_ordered' => 'float',
        'quantity_received' => 'float',
        'unit_price' => 'float',
        'total' => 'float',
    ];

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo( PurchaseOrder::class, 'purchase_order_id' );
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo( Product::class, 'product_id' );
    }
}
