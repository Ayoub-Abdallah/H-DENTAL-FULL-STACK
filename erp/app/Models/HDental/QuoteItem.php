<?php

namespace App\Models\HDental;

use App\Models\NsModel;
use App\Models\Product;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuoteItem extends NsModel
{
    protected $table = 'hdental_quote_items';

    protected $guarded = [];

    protected $casts = [
        'quantity' => 'float',
        'unit_price' => 'float',
        'discount_percentage' => 'float',
        'total' => 'float',
    ];

    public function quote(): BelongsTo
    {
        return $this->belongsTo( Quote::class, 'quote_id' );
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo( Product::class, 'product_id' );
    }
}
