<?php

namespace App\Models\HDental;

use App\Models\NsModel;
use App\Models\Product;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeliveryNoteItem extends NsModel
{
    protected $table = 'hdental_delivery_note_items';

    protected $guarded = [];

    protected $casts = [
        'quantity_ordered' => 'float',
        'quantity_delivered' => 'float',
        'unit_price' => 'float',
        'discount_percentage' => 'float',
        'total' => 'float',
    ];

    public function deliveryNote(): BelongsTo
    {
        return $this->belongsTo( DeliveryNote::class, 'delivery_note_id' );
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo( Product::class, 'product_id' );
    }
}
