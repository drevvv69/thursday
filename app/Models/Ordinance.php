<?php

namespace App\Models;

use App\Services\OrdinanceMatcher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An ordinance that can be suggested for a concern.
 *
 * @property int $id
 * @property string|null $number
 * @property string $title
 * @property string $category
 * @property array|null $keywords
 * @property array|null $sections
 * @property string|null $file_path
 * @property string|null $file_name
 * @property string|null $published_by
 */
class Ordinance extends Model
{
    /** Inactive ordinances are never suggested for concerns. */
    public const STATUSES = ['Active', 'Amended', 'Pending effectivity', 'Inactive'];
    public const CITIZEN_STATUSES = ['Active'];

    protected $fillable = ['number', 'title', 'category', 'category_id', 'status', 'jurisdiction', 'ordinance_type', 'version', 'enacted_on', 'published_by', 'keywords', 'summary', 'sections', 'file_path', 'file_name'];

    /** Active ordinances eligible for concern matching and published counts. */
    public function scopePublished($query)
    {
        return $query->where('status', 'Active');
    }

    /** Only Municipal Victoria regulatory ordinances are eligible for WSM matching. */
    public function scopeMatchingEligible($query)
    {
        return $query
            ->where('jurisdiction', 'Municipality of Victoria')
            ->where('status', 'Active')
            ->where('ordinance_type', 'Regulatory');
    }

    public function displayLabel(): string
    {
        $number = trim((string) $this->number);
        $title = trim((string) $this->title);
        if ($number === '') {
            return $title;
        }

        preg_match('/(\d+(?:-\d+)*)/', $number, $numberMatch);
        $digits = $numberMatch[1] ?? '';
        $numberLabel = $digits !== '' ? 'Ord. No. '.$digits : 'Ord. No. '.trim($number);
        $title = self::cleanTitle($title, $digits);

        return trim($numberLabel.' — '.$title, " \t\n\r\0\x0B-");
    }

    public static function cleanTitle(string $title, string $numberDigits = ''): string
    {
        $title = preg_replace('/\s+/', ' ', trim($title)) ?? trim($title);
        if ($numberDigits !== '') {
            $title = preg_replace(
                '/^\s*(?:Municipal\s+)?(?:Ordinance|Ord\.)\s*No\.?\s*'.preg_quote($numberDigits, '/').'\s*(?:[-:]\s*)?/i',
                '',
                $title
            ) ?? $title;
        }
        $title = preg_replace('/^\s*(?:AN\s+)?ORDINANCE(?:\s+ORDINANCE)*\s+/i', '', $title) ?? $title;
        $title = preg_replace('/\b([A-Za-z]+)\s+\1\b/iu', '$1', $title) ?? $title;
        $title = preg_replace('/^\s*(?:AN\s+)?ORDINANCE(?:\s+ORDINANCE)*\s+/i', '', $title) ?? $title;

        return trim($title);
    }

    public function isMatchingEligible(): bool
    {
        return $this->jurisdiction === 'Municipality of Victoria'
            && $this->status === 'Active'
            && $this->ordinance_type === 'Regulatory';
    }

    /** Ordinances available in the citizen-facing register. */
    public function scopeVisibleToCitizens($query)
    {
        return $query
            ->whereIn('status', self::CITIZEN_STATUSES)
            ->where('jurisdiction', 'Municipality of Victoria');
    }

    public function isVisibleToCitizens(): bool
    {
        return in_array($this->status, self::CITIZEN_STATUSES, true)
            && $this->jurisdiction === 'Municipality of Victoria';
    }

    /** How columns are converted: keywords and sections become arrays, enacted_on becomes a date. */
    protected function casts(): array
    {
        return [
            'keywords'   => 'array',
            'sections'   => 'array',
            'enacted_on' => 'date',
        ];
    }

    /** The suggestions that point to this ordinance. */
    public function matches() { return $this->hasMany(ConcernMatch::class); }

    public function authors(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'ordinance_authors')->withTimestamps();
    }

    public function categoryRecord(): BelongsTo
    {
        return $this->belongsTo(ConcernCategory::class, 'category_id');
    }

    public function keywordEntries(): HasMany
    {
        return $this->hasMany(OrdinanceKeyword::class);
    }

    public function categoryDisplayName(): string
    {
        $category = $this->relationLoaded('categoryRecord')
            ? $this->getRelation('categoryRecord')
            : $this->categoryRecord()->first();

        if ($category) {
            return $category->name;
        }

        if (! $this->category) {
            return 'Others';
        }

        return config('concerns.categories.'.$this->category.'.label', $this->category);
    }

    /** Colour of the status badge: green, red or amber. */
    public function statusClass(): string
    {
        return match ($this->status) {
            'Active'   => 'green',
            'Inactive' => 'red',
            default    => 'amber',
        };
    }

    /** The section whose text shares the most keywords with the concern (first section if none). */
    public function bestSection(array $hits): ?array
    {
        $sections = $this->sections ?: [];
        $best = $sections[0] ?? null;
        $top  = -1;

        foreach ($sections as $s) {
            $score = 0;
            foreach ($hits as $h) {
                if ($h !== '' && preg_match('/\b'.preg_quote($h, '/').'/iu', $s['text'] ?? '')) $score++;
            }
            if ($score > $top) { $top = $score; $best = $s; }
        }

        return $best;
    }
}
