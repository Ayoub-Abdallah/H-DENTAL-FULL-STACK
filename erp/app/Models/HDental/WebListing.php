<?php

namespace App\Models\HDental;

use App\Models\NsModel;
use App\Models\Product;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Online listing of a POS product: published or not on the shop, its
 * Arabic / English texts and the state of the last synchronisation.
 *
 * @property array<string, string>|null $image_keys source image URL => key of the copy stored by the shop
 */
class WebListing extends NsModel
{
    const BADGES = [ 'top', 'new', 'promo' ];

    protected $table = 'hdental_web_listings';

    protected $guarded = [];

    protected $casts = [
        'published' => 'boolean',
        'featured' => 'boolean',
        'retail_confirmed' => 'boolean',
        'compare_at_price' => 'float',
        'image_keys' => 'array',
        'pushed_at' => 'datetime',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo( Product::class, 'product_id' );
    }
}
