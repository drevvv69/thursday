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
    <select class="form-select" id="fc" name="category"><option value="">All categories</option>
      @foreach($cats as $k => $c)@if(($c['selectable'] ?? true) || $k === 'other')<option value="{{ $k }}" @selected(($filters['category'] ?? '') === $k)>{{ $c['label'] }}</option>@endif @endforeach
    </select></div>
  <div><label for="fs">Status</label>
    <select class="form-select" id="fs" name="status"><option value="">All statuses</option>
      @foreach(['Needs review', 'Reviewed', 'Disapproved', 'Unmatched', 'No ordinance found'] as $s)<option @selected(($filters['status'] ?? '') === $s)>{{ $s }}</option>@endforeach
    </select></div>
  <div><label for="fb">Barangay</label>
    <select class="form-select" id="fb" name="barangay"><option value="">All barangays</option>
      @foreach(config('concerns.barangays') as $b)<option value="{{ $b }}" @selected(($filters['barangay'] ?? '') === $b)>{{ $b }}</option>@endforeach
    </select></div>
  <div class="office-queue-toggle">
    <input class="office-queue-checkbox" type="checkbox" id="my-office-queue" name="my_office" value="1" @checked($filters['my_office'] ?? false)>
    <label for="my-office-queue">My Office Queue</label>
  </div>
  <div class="btns"><button class="btn primary" type="submit">Filter</button><a class="btn" href="{{ route('staff.concerns.index') }}">Reset</a></div>
</form>

<section class="card flush assigned-concerns-card">
  <div class="table-card-header">
    <h2>Assigned concerns</h2>
    <x-data-toolbar
      :count="$concerns->total().' records'"
      :csv-url="route('staff.concerns.export-csv', request()->query())"
      :pdf-url="route('staff.concerns.export-pdf', request()->query())"
    />
  </div>
  <div class="table-responsive assigned-concerns-table-container">
    <table class="table victoria-table concern-list-table assigned-concerns-table assigned-concerns-compact-table">
      <caption>Community concerns</caption>
      <colgroup><col style="width:16%"><col style="width:22%"><col style="width:32%"><col style="width:18%"><col style="width:12%"></colgroup>
      <thead><tr><th scope="col">Reference &amp; Date</th><th scope="col">Complainant &amp; Barangay</th><th scope="col">Category</th><th scope="col">Status</th><th scope="col" class="concern-action-heading">Action</th></tr></thead>
      <tbody>
      @forelse($concerns as $c)
        @php
          $categoryKey = $c->categoryKeys()[0] ?? 'other';
          $categoryLabel = $cats[$categoryKey]['label'] ?? ucfirst($categoryKey);
          $status = $c->staffStatus();
          $strikeCount = (int) ($c->user?->violation_count ?? 0);
        @endphp
        <tr>
          <td data-label="Reference &amp; Date">
            <strong class="concern-compact-reference victoria-reference">{{ $c->reference }}</strong>
            <span class="concern-compact-subtext victoria-date">{{ $c->submitted_at?->format('d M Y') ?? '—' }}</span>
          </td>
          <td data-label="Complainant &amp; Barangay">
            <span class="concern-compact-name" title="{{ $c->user?->name ?: 'Unknown complainant' }}">{{ $c->user?->name ?: '—' }}</span>
            <span class="concern-compact-subtext">{{ $c->barangay ?: '—' }}</span>
          </td>
          <td data-label="Category"><span class="concern-compact-category" title="{{ $categoryLabel }}">{{ $categoryLabel }}</span></td>
          <td data-label="Status" class="victoria-status">
            <span class="badge table-status-badge victoria-status-badge {{ $status[1] }}">{{ $status[0] }}</span>
            @if($c->matchedOrdinance)
              <span class="concern-compact-status-detail">Ord. {{ $c->matchedOrdinance->number }}</span>
            @elseif($strikeCount > 0)
              <span class="concern-compact-status-detail">Strike {{ $strikeCount }}</span>
            @endif
          </td>
          <td data-label="Action" class="concern-compact-action">
            <button type="button" class="btn small-btn outline" data-open="concern-detail-{{ $c->id }}">View</button>
          </td>
        </tr>
      @empty
        <tr><td colspan="5" class="empty">No concerns match your filters.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
  @include('partials.pager', ['p' => $concerns])
</section>

@foreach($concerns as $c)
  @php
    $categoryKey = $c->categoryKeys()[0] ?? 'other';
    $categoryLabel = $cats[$categoryKey]['label'] ?? ucfirst($categoryKey);
    $status = $c->staffStatus();
    $strikeCount = (int) ($c->user?->violation_count ?? 0);
    $matchedOrdinance = $c->matchedOrdinance
      ? trim(($c->matchedOrdinance->number ? $c->matchedOrdinance->number.' · ' : '').$c->matchedOrdinance->title)
      : '—';
  @endphp
  <dialog id="concern-detail-{{ $c->id }}" class="dialog concern-quick-view" aria-labelledby="concern-detail-title-{{ $c->id }}">
    <div class="concern-quick-view-header">
      <div>
        <span class="muted small">Concern details</span>
        <h2 id="concern-detail-title-{{ $c->id }}">{{ $c->reference }}</h2>
      </div>
      <button type="button" class="account-edit-close" data-close aria-label="Close concern details">×</button>
    </div>
    <div class="concern-quick-view-body victoria-table">
      <dl>
        <div><dt>Date Submitted</dt><dd class="victoria-date">{{ $c->submitted_at?->format('d M Y, h:i A') ?? '—' }}</dd></div>
        <div><dt>Complainant</dt><dd>{{ $c->user?->name ?: '—' }}</dd></div>
        <div><dt>Barangay</dt><dd>{{ $c->barangay ?: '—' }}</dd></div>
        <div><dt>Category</dt><dd>{{ $categoryLabel }}</dd></div>
        <div><dt>Status</dt><dd class="victoria-status"><span class="badge table-status-badge victoria-status-badge {{ $status[1] }}">{{ $status[0] }}</span></dd></div>
        <div><dt>Specific Location</dt><dd>{{ $c->location ?: 'Not recorded' }}</dd></div>
        <div><dt>Assigned Office</dt><dd class="victoria-assigned-office">{{ $c->assigned_to ?: 'Not assigned' }}</dd></div>
        <div><dt>Matched Ordinance</dt><dd>{{ $matchedOrdinance }}</dd></div>
        <div><dt>Strike Count</dt><dd class="victoria-number">{{ $strikeCount }}</dd></div>
        <div><dt>Date Resolved</dt><dd>{{ $c->resolved_at?->format('d M Y') ?? 'Not resolved' }}</dd></div>
        <div class="concern-quick-view-description"><dt>Description</dt><dd class="victoria-description">{{ $c->description }}</dd></div>
      </dl>
    </div>
    <footer class="concern-quick-view-footer">
      <button type="button" class="btn" data-close>Close</button>
      <a class="btn primary" href="{{ route('staff.concerns.show', $c) }}">Open full record</a>
    </footer>
  </dialog>
@endforeach
@endsection
