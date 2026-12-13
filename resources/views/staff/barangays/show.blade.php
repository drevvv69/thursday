{{-- One barangay: overview, its concerns, and the ordinances matched there. --}}
@extends('layouts.staff')
@section('title', 'Barangay Detail')
@section('crumb', 'Barangay detail')
@section('crumb-parent', 'Barangay directory')
@section('crumb-parent-url', route('staff.barangays.index'))
@section('back-url', route('staff.barangays.index'))
@section('back-label', 'Back to barangay directory')

@section('content')
@php
    $cats = config('concerns.categories');
@endphp
<div class="page-head"><div><h1>{{ $name }}</h1><p>{{ $total }} concerns recorded • {{ $matched }} matched • {{ $unmatched }} unmatched</p></div></div>

<div data-tabs data-initial="{{ $tab }}">
  <div class="tabs" role="tablist">
    <button type="button" data-tab="ov" role="tab">Overview</button>
    <button type="button" data-tab="co" role="tab">Concerns</button>
    <button type="button" data-tab="or" role="tab">Ordinances</button>
  </div>

  {{-- Overview --}}
  <div data-panel="ov">
    <div class="row g-3 shared-kpi-grid" aria-label="{{ $name }} concern summary">
      <x-kpi-card label="Total concerns" :value="$total" :href="route('staff.concerns.index', ['barangay' => $name])" detail="All time" primary>
        <x-slot:icon><svg viewBox="0 0 24 24"><path d="M7 3h8l4 4v14H7z"/><path d="M15 3v5h5M10 12h6M10 16h6"/></svg></x-slot:icon>
      </x-kpi-card>
      <x-kpi-card label="Unmatched concerns" :value="$unmatched" :href="route('staff.concerns.index', ['barangay' => $name, 'status' => 'Needs review'])" detail="Need an ordinance link">
        <x-slot:icon><svg viewBox="0 0 24 24"><path d="M12 3v10m0 4h.01"/><circle cx="12" cy="12" r="9"/></svg></x-slot:icon>
      </x-kpi-card>
      <x-kpi-card label="Recurring issues" :value="$recurring" :href="route('staff.recurring', ['barangay' => $name])" detail="View recurring issues">
        <x-slot:icon><svg viewBox="0 0 24 24"><path d="M4 17 9 12l4 3 7-8"/><path d="M15 7h5v5"/></svg></x-slot:icon>
      </x-kpi-card>
    </div>
    <div class="grid-main mb">
      <section class="card">
        <h2>By primary category</h2>
        <p class="muted small">Counted by the first category of each concern.</p>
        <div class="bars mt">
          @foreach($cats as $k => $c)
            @php $n = $primary[$k] ?? 0; @endphp
            <div class="b"><span>{{ $c['label'] }}</span><div class="bar"><i style="width:{{ $total ? round($n / $total * 100) : 0 }}%"></i></div><em>{{ $n }}</em></div>
          @endforeach
        </div>
      </section>
      <section class="card">
        <h2>Quick facts</h2>
        <div class="kv"><span>Match rate</span><b>{{ $total ? round($matched / $total * 100) : 0 }}%</b></div>
        <div class="kv"><span>Share of all concerns</span><b>{{ $share }}%</b></div>
        <div class="kv"><span>Concerns listed</span><b>{{ $total }}</b></div>
      </section>
    </div>
    <section class="card flush">
      <div style="padding:16px 18px 6px"><h2>Concerns linked to {{ $name }}</h2><p class="muted small">Newest first.</p></div>
      <div class="table-responsive table-wrap"><table class="table concern-list-table">
        <colgroup><col style="width:20%"><col style="width:43%"><col style="width:22%"><col style="width:15%"></colgroup>
        <thead><tr><th>REFERENCE &amp; DATE</th><th>CONCERN &amp; CATEGORY</th><th>LOCATION</th><th>FISCAL YEAR</th></tr></thead>
        <tbody>
        @forelse($overview as $c)
          @php($categoryLabels = collect($c->categoryKeys())->map(fn ($key) => $cats[$key]['label'] ?? ucfirst($key))->implode(' · '))
          <tr class="clickable" data-href="{{ route('staff.concerns.show', $c) }}">
            <td><span class="concern-list-reference">{{ $c->reference }}</span><span class="concern-list-date">{{ $c->submitted_at->format('d M Y') }}</span></td>
            <td><span class="concern-list-description">{{ \Illuminate\Support\Str::limit($c->description, 180) }}</span><span class="concern-category-tag" title="{{ $categoryLabels }}">{{ $categoryLabels }}</span></td>
            <td><span class="concern-list-location">{{ $c->barangay }}</span><span class="concern-list-reporter">Reporter: {{ $c->registered_barangay ?: ($c->user?->barangay?->name ?: 'Not recorded') }}</span></td>
            <td>{{ $c->matchedOrdinance?->enacted_on?->format('Y') ?? '—' }}</td>
          </tr>
        @empty
          <tr><td colspan="4" class="empty">No concerns to show.</td></tr>
        @endforelse
        </tbody></table></div>
      @include('partials.pager', ['p' => $overview])
    </section>
  </div>

  {{-- Concerns (with a status filter) --}}
  <div data-panel="co" hidden>
    <form class="filters card" method="GET" action="{{ route('staff.barangays.show', $name) }}">
      <input type="hidden" name="tab" value="co">
      <div><label for="cs">Status</label>
        <select class="form-select" id="cs" name="status"><option value="">All statuses</option>
          @foreach(['Needs review', 'Reviewed', 'Disapproved', 'Unmatched', 'No ordinance found'] as $s)<option @selected($status === $s)>{{ $s }}</option>@endforeach
        </select></div>
      <div class="btns"><button class="btn primary" type="submit">Filter</button><a class="btn" href="{{ route('staff.barangays.show', [$name, 'tab' => 'co']) }}">Reset</a></div>
    </form>
    <section class="card flush">
      <div class="table-responsive table-wrap"><table class="table concern-list-table">
        <colgroup><col style="width:20%"><col style="width:43%"><col style="width:22%"><col style="width:15%"></colgroup>
        <thead><tr><th>REFERENCE &amp; DATE</th><th>CONCERN &amp; CATEGORY</th><th>LOCATION</th><th>FISCAL YEAR</th></tr></thead>
        <tbody>
        @forelse($concerns as $c)
          @php($categoryLabels = collect($c->categoryKeys())->map(fn ($key) => $cats[$key]['label'] ?? ucfirst($key))->implode(' · '))
          <tr class="clickable" data-href="{{ route('staff.concerns.show', $c) }}">
            <td><span class="concern-list-reference">{{ $c->reference }}</span><span class="concern-list-date">{{ $c->submitted_at->format('d M Y') }}</span></td>
            <td><span class="concern-list-description">{{ \Illuminate\Support\Str::limit($c->description, 180) }}</span><span class="concern-category-tag" title="{{ $categoryLabels }}">{{ $categoryLabels }}</span></td>
            <td><span class="concern-list-location">{{ $c->barangay }}</span><span class="concern-list-reporter">Reporter: {{ $c->registered_barangay ?: ($c->user?->barangay?->name ?: 'Not recorded') }}</span></td>
            <td>{{ $c->matchedOrdinance?->enacted_on?->format('Y') ?? '—' }}</td>
          </tr>
        @empty
          <tr><td colspan="4" class="empty">No concerns to show.</td></tr>
        @endforelse
        </tbody></table></div>
      @include('partials.pager', ['p' => $concerns])
    </section>
  </div>

  {{-- Ordinances matched here --}}
  <div data-panel="or" hidden>
    <section class="card flush">
      <div style="padding:16px 18px 6px"><h2>Ordinances matched here</h2><p class="muted small">Each concern is counted once, under its best ordinance.</p></div>
      <div class="table-responsive table-wrap"><table class="table">
        <thead><tr><th>Ordinance</th><th>Category</th><th class="num">Concerns</th><th></th></tr></thead>
        <tbody>
        @forelse($counts as $id => $n)
          @php $o = $ordinances[$id] ?? null; @endphp
          @if($o)
          <tr><td><b>{{ $o->title }}</b><div class="muted small">{{ $o->number }}</div></td>
            <td><div class="chips"><span class="chip {{ $cats[$o->category]['cls'] ?? 'other' }}">{{ $o->categoryDisplayName() }}</span></div></td>
            <td class="num">{{ $n }}</td><td><a href="{{ route('staff.ordinances.show', $o) }}">View</a></td></tr>
          @endif
        @empty
          <tr><td colspan="4" class="empty">No ordinance matches yet.</td></tr>
        @endforelse
        </tbody></table></div>
    </section>
  </div>
</div>
@endsection
