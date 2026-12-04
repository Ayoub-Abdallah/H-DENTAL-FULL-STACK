<?php

namespace App\Models\HDental;

use App\Models\NsModel;

/**
 * @property string $type
 * @property int    $year
 * @property int    $last_number
 */
class Sequence extends NsModel
{
    protected $table = 'hdental_sequences';

    protected $guarded = [];
}
