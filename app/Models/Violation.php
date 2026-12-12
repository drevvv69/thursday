<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A manual case or user strike in the shared violation archive. */
class Violation extends Model
{
    public const STATUSES = ['open', 'resolved', 'dismissed'];
    public const USER_VIOLATION_REASONS = ['sexual_harassment', 'troll_spam', 'misinformation'];

    protected $fillable = [
        'reference', 'barangay', 'category', 'description', 'occurred_at', 'status', 'created_by', 'updated_by',
        'user_id', 'concern_id', 'ordinance_id', 'cited_user_id', 'recorded_by', 'reason', 'reasons', 'remarks', 'action_taken', 'cleared_at',
    ];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'date',
            'cleared_at' => 'datetime',
            'reasons' => 'array',
        ];
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function concern()
    {
        return $this->belongsTo(Concern::class);
    }

    public function ordinance(): BelongsTo
    {
        return $this->belongsTo(Ordinance::class);
    }

    public function citedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cited_user_id');
    }

    public function recorder()
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
