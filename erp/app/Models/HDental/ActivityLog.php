<?php

namespace App\Models\HDental;

use App\Models\NsModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Historique des opérations (audit trail).
 */
class ActivityLog extends NsModel
{
    const UPDATED_AT = null;

    protected $table = 'hdental_activity_logs';

    protected $guarded = [];

    protected $casts = [
        'properties' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo( User::class, 'user_id' );
    }
}
