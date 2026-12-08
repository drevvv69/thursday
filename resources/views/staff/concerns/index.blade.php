{{-- All concerns with search, status, barangay and category filters. --}}
@extends('layouts.staff')
@section('title', 'Assigned Concerns')
@section('heading', 'Assigned Concerns')
@section('lead', 'Review and track every concern submitted by citizens.')
@section('crumb', 'Assigned Concerns')

@section('content')
@php $cats = config('concerns.categories'); @endphp

<form class="filters sb-filter-bar card" method="GET" action="{{ route('staff.concerns.index') }}">
  <div><label for="fq">Search</label><input type="search" id="fq" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Reference, keyword or barangay"></div>
  <div><label for="fc">Category</label>
    <select id="fc" name="category"><option value="">All categories</option>
      @foreach($cats as $k => $c)@if($c['selectable'] ?? true)<option value="{{ $k }}" @selected(($filters['category'] ?? '') === $k)>{{ $c['label'] }}</option>@endif @endforeach
    </select></div>
  <div><label for="fs">Status</label>
    <select id="fs" name="status"><option value="">All statuses</option>
      @foreach(['Needs review', 'Reviewed', 'Disapproved', 'Unmatched', 'No ordinance found'] as $s)<option @selected(($filters['status'] ?? '') === $s)>{{ $s }}</option>@endforeach
    </select></div>
  <div><label for="fb">Barangay</label>
    <select id="fb" name="barangay"><option value="">All barangays</option>
      @foreach(config('concerns.barangays') as $b)<option value="{{ $b }}" @selected(($filters['barangay'] ?? '') === $b)>{{ $b }}</option>@endforeach
    </select></div>
  <div class="btns"><button class="btn primary" type="submit">Filter</button><a class="btn" href="{{ route('staff.concerns.index') }}">Reset</a></div>
</form>

<section class="card flush">
  <div class="table-card-header">
    <h2>Assigned concerns</h2>
    <p class="muted small">Showing {{ $concerns->firstItem() ?? 0 }}–{{ $concerns->lastItem() ?? 0 }} of {{ $concerns->total() }} records</p>
  </div>
  <div class="table-wrap">
    <table class="table concern-list-table assigned-concerns-table" data-sortable>
      <caption>Community concerns</caption>
      <colgroup><col style="width:18%"><col style="width:37%"><col style="width:18%"><col style="width:14%"><col style="width:13%"></colgroup>
      <thead><tr><th scope="col" data-sort-type="text">REFERENCE &amp; DATE</th><th scope="col" data-sort-type="text">CONCERN &amp; CATEGORY</th><th scope="col" data-sort-type="text">LOCATION</th><th scope="col" data-sort-type="text">STATUS</th><th scope="col">ACTION</th></tr></thead>
      <tbody>
      @forelse($concerns as $c)
        @php
          $categoryLabels = collect($c->categoryKeys())->map(fn ($key) => $cats[$key]['label'] ?? ucfirst($key))->implode(' · ');
          $status = $c->staffStatus();
        @endphp
        <tr class="clickable" data-href="{{ route('staff.concerns.show', $c) }}">
          <td data-label="REFERENCE &amp; DATE" data-sort="{{ $c->reference }}">
            <span class="concern-list-reference">{{ $c->reference }}</span>
            <span class="concern-list-date">{{ $c->submitted_at->format('j M Y') }}</span>
          </td>
          <td data-label="CONCERN &amp; CATEGORY" data-sort="{{ $c->description }}">
            <span class="concern-list-description">{{ \Illuminate\Support\Str::limit($c->description, 180) }}</span>
            <span class="concern-category-tag" title="{{ $categoryLabels }}">{{ $categoryLabels }}</span>
          </td>
          <td data-label="LOCATION" data-sort="{{ $c->barangay }}">
            <span class="concern-list-location">{{ $c->barangay }}</span>
            <span class="concern-list-reporter">Reporter: {{ $c->registered_barangay ?: ($c->user?->barangay?->name ?: 'Not recorded') }}</span>
          </td>
          <td class="concern-list-status" data-label="STATUS" data-sort="{{ $status[0] }}"><span class="badge table-status-badge {{ $status[1] }}">{{ $status[0] }}</span></td>
          <td class="concern-list-action" data-label="ACTION"><a class="concern-review-link" href="{{ route('staff.concerns.show', $c) }}">Review <span aria-hidden="true">›</span></a></td>
        </tr>
      @empty
        <tr><td colspan="5" class="empty">No concerns match your filters.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
  @include('partials.pager', ['p' => $concerns])
</section>
@endsection
