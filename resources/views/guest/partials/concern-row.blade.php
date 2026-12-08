@php
    $categoryLabels = collect($concern->categoryKeys())
        ->map(fn ($key) => config("concerns.categories.{$key}.label", ucfirst($key)))
        ->take(2)
        ->implode(' · ');
    $publicStatus = $concern->resolved_at ? 'Resolved' : ($concern->reviewed_at ? 'Reviewed' : 'In progress');
    $publicStatusClass = match ($publicStatus) {
        'Resolved' => 'green',
        'Reviewed' => 'blue',
        default => 'review',
    };
@endphp
<tr>
  <td data-label="CONCERN TYPE">{{ $categoryLabels }}</td>
  <td data-label="BARANGAY">{{ $concern->barangay }}</td>
  <td class="guest-public-date" data-label="REPORTED">{{ $concern->submitted_at?->format('M j, Y') ?? 'Not recorded' }}</td>
  <td data-label="STATUS"><span class="badge {{ $publicStatusClass }}">{{ $publicStatus }}</span></td>
</tr>
