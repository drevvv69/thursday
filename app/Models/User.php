<?php

namespace App\Models;

use App\Support\PsnFormatter;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use InvalidArgumentException;

/** An account. Admins, SB members and citizens are all stored here, told apart by the role column. */
class User extends Authenticatable
{
    use SoftDeletes;

    public const STATUS_PENDING = 'pending';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_INACTIVE = 'inactive';
    public const STATUS_SUSPENDED = 'suspended';

    protected $fillable = [
        'name', 'first_name', 'middle_name', 'last_name', 'username', 'employee_id', 'office_or_committee', 'id_number', 'birthdate', 'barangay_id', 'psn',
        'email', 'mobile', 'password', 'must_change_password', 'is_victoria_masterlist', 'is_active', 'is_activated', 'status',
        'password_changed_at', 'verified_at', 'terms_accepted_at', 'last_login_at', 'committees', 'residency_proof_path',
        'role',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password'             => 'hashed',
            'must_change_password' => 'boolean',
            'is_victoria_masterlist' => 'boolean',
            'is_active'            => 'boolean',
            'is_activated'         => 'boolean',
            'violation_count'      => 'integer',
            'birthdate'            => 'date',
            'email_verified_at'    => 'datetime',
            'password_changed_at'  => 'datetime',
            'verified_at'          => 'datetime',
            'terms_accepted_at'    => 'datetime',
            'last_login_at'        => 'datetime',
            'verification_sent_at' => 'datetime',
            'submission_suspended_until' => 'datetime',
            'committees'            => 'array',
        ];
    }

    public function setPsnAttribute(?string $value): void
    {
        if ($value === null || trim($value) === '') {
            $this->attributes['psn'] = null;
            return;
        }

        $normalized = PsnFormatter::normalize($value);
        if ($normalized === null) {
            throw new InvalidArgumentException('A PSN must contain exactly 12 digits.');
        }

        $this->attributes['psn'] = $normalized;
    }

    public function maskedPsn(): ?string
    {
        return PsnFormatter::mask($this->psn);
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isVerifiedCitizen(): bool
    {
        return $this->role === 'citizen'
            && ($this->is_victoria_masterlist || $this->verified_at !== null)
            && $this->status === self::STATUS_ACTIVE
            && $this->is_active
            && ! $this->must_change_password;
    }

    public function isSbMember(): bool
    {
        return $this->role === 'sb_member';
    }

    public function isEnvironmentCommitteeMember(): bool
    {
        $environmentCommittee = (string) config('admin.environment_decision_committee', '');

        return $this->isSbMember()
            && $environmentCommittee !== ''
            && $this->committeeAssignments()
                ->where('committees.key', $environmentCommittee)
                ->exists();
    }

    public function committeeAssignments(): BelongsToMany
    {
        return $this->belongsToMany(Committee::class, 'committee_assignments', 'user_id', 'committee_key', 'id', 'key')
            ->withTimestamps();
    }

    public function barangay(): BelongsTo
    {
        return $this->belongsTo(Barangay::class);
    }

    public function homeRoute(): string
    {
        return match ($this->role) {
            'admin' => 'admin.members.index',
            'staff' => 'staff.concerns.index',
            'sb_member' => 'staff.concerns.index',
            'citizen' => 'citizen.dashboard',
            default => abort(403, 'This account has an invalid role.'),
        };
    }

    public function roleLabel(): string
    {
        return config("admin.roles.{$this->role}.label", ucfirst($this->role));
    }

    public function notifications()
    {
        return $this->hasMany(Notification::class);
    }

    public function violations()
    {
        return $this->hasMany(UserViolation::class);
    }

    public function authoredOrdinances(): BelongsToMany
    {
        return $this->belongsToMany(Ordinance::class, 'ordinance_authors')->withTimestamps();
    }

    public function allows(string $permission): bool
    {
        if ($this->isAdmin()) return true;

        return RolePermission::mapFor($this->role)[$permission] ?? false;
    }

    public static function otherActiveAdminExists(User $except): bool
    {
        return static::where('role', 'admin')->where('is_active', true)->where('id', '!=', $except->id)->exists();
    }
}
