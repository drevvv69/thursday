<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Notification extends Model
{
    protected $fillable = ['user_id', 'concern_id', 'title', 'message', 'type', 'link', 'read_at'];

    public static function formatWaitingDays(?string $message): string
    {
        return preg_replace_callback(
            '/\b(\d+(?:\.\d+)?)\s+days waiting\b/i',
            static function (array $matches): string {
                $days = (int) floor((float) $matches[1]);

                return $days.' '.($days === 1 ? 'day' : 'days').' waiting';
            },
            $message ?? '',
        ) ?? ($message ?? '');
    }

    public static function strikeSeverityFor(?string $type): ?array
    {
        return match ($type) {
            'strike_warning' => ['class' => 'warning', 'label' => 'Warning'],
            'strike_suspension' => ['class' => 'suspension', 'label' => '7-Day Cooldown'],
            'strike_blocked' => ['class' => 'blocked', 'label' => 'Account Suspended'],
            default => null,
        };
    }

    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
