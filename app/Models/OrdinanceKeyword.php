<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrdinanceKeyword extends Model
{
    protected $fillable = ['ordinance_id', 'keyword', 'word_type'];

    public function ordinance(): BelongsTo
    {
        return $this->belongsTo(Ordinance::class);
    }
}
