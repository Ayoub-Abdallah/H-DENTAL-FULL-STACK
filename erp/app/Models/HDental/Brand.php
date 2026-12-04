<?php

namespace App\Models\HDental;

use App\Models\NsModel;
use App\Models\Product;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int    $id
 * @property string $name
 * @property string $country
 * @property string $description
 */
class Brand extends NsModel
{
    protected $table = 'hdental_brands';

    protected $guarded = [];

    public function products(): HasMany
    {
        return $this->hasMany( Product::class, 'brand_id' );
    }
}
