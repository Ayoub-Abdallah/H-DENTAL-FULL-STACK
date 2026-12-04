<?php

namespace App\Models\HDental;

use App\Models\NsModel;

/**
 * Article de la base de connaissances de l'assistant (FAQ, conditions, conseils…).
 */
class KbArticle extends NsModel
{
    protected $table = 'hdental_kb_articles';

    protected $guarded = [];

    protected $casts = [
        'is_active' => 'boolean',
    ];
}
