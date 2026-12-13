{{-- Activity log of a concern, newest first. Usage: @include('partials.timeline', ['concern' => $concern]) --}}
@php
    $events = collect([['t' => $concern->submitted_at, 'text' => 'Concern submitted by citizen', 'kind' => 'submitted']]);
    if ($concern->matched_at) $events->push(['t' => $concern->matched_at, 'text' => 'Concern analyzed and matched to candidate ordinances automatically', 'kind' => 'matched']);
    foreach ($concern->logs as $l) $events->push([
        't' => $l->created_at,
        'text' => $l->text.($l->user ? ' (by '.$l->user->name.')' : ''),
        'kind' => str_starts_with($l->text, 'Viewed by staff') ? 'viewed' : 'activity',
    ]);
    $events = $events->sortByDesc('t');
@endphp
<ul class="timeline">
    @foreach($events as $e)
        <li data-event-kind="{{ $e['kind'] }}"><b>{{ $e['text'] }}</b><span>{{ $e['t']->format('d M Y, h:i A') }}</span></li>
    @endforeach
</ul>
