<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Unclaimed resident identity references used only for one-time account activation. */
class BarangayMasterlist extends Model
{
    protected $table = 'barangay_masterlist';

    protected $fillable = [
        'first_name',
        'middle_name',
        'last_name',
        'suffix',
        'birthdate',
        'barangay_id',
        'is_claimed',
        'claimed_user_id',
    ];

    protected function casts(): array
    {
        return [
            'birthdate' => 'date',
            'is_claimed' => 'boolean',
        ];
    }

    public function barangay(): BelongsTo
    {
        return $this->belongsTo(Barangay::class);
    }

    public function claimedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'claimed_user_id');
    }
}
