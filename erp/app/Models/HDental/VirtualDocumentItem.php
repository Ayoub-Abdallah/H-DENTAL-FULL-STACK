<?php

namespace App\Models\HDental;

use App\Models\NsModel;
use App\Models\Product;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VirtualDocumentItem extends NsModel
{
    protected $table = 'hdental_virtual_document_items';

    protected $guarded = [];

    protected $casts = [
        'quantity' => 'float',
        'unit_price' => 'float',
        'discount_percentage' => 'float',
        'total' => 'float',
    ];

    public function document(): BelongsTo
    {
        return $this->belongsTo( VirtualDocument::class, 'document_id' );
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo( Product::class, 'product_id' );
    }
}
