<?php

namespace App\Models\HDental;

use App\Models\Customer;
use App\Models\NsModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Legal and commercial details of a dental customer (cabinet, clinique...).
 */
class CustomerProfile extends NsModel
{
    protected $table = 'hdental_customer_profiles';

    protected $guarded = [];

    public function customer(): BelongsTo
    {
        return $this->belongsTo( Customer::class, 'customer_id' );
    }
}
