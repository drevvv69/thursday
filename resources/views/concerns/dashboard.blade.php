@extends('layouts.citizen')
@section('title', 'My concerns')
@section('crumb', 'My concerns')

@section('content')
@php $cats = config('concerns.categories'); @endphp
<div class="citizen-dashboard">
  <section class="citizen-dashboard-hero" aria-labelledby="citizen-dashboard-title">
    <div class="citizen-dashboard-hero-copy">
      <p class="citizen-dashboard-kicker"><span class="citizen-dashboard-kicker-dot" aria-hidden="true"></span><span>Citizen concern portal</span></p>
      <h1 id="citizen-dashboard-title">My <span class="citizen-dashboard-hero-highlight">concerns</span></h1>
      <p class="citizen-dashboard-intro">Track your reports through municipal review, or submit a new waste and sanitation concern in a few simple steps.</p>
      <div class="citizen-dashboard-actions">
        <a class="btn citizen-dashboard-primary" href="{{ route('concerns.create') }}">Submit a concern <span aria-hidden="true">→</span></a>
        <a class="citizen-dashboard-secondary" href="#recent-concerns">View my submissions <span aria-hidden="true">↓</span></a>
      </div>
    </div>
  </section>

  <section class="dashboard-overview" aria-labelledby="dashboard-overview-title">
    <div class="dashboard-section-heading">
      <div>
        <p class="dashboard-eyebrow">Your activity</p>
        <h2 id="dashboard-overview-title">Report overview</h2>
      </div>
    </div>
    <div class="kpi-grid stats civic-kpi-grid civic-kpi-grid--four">
      <a class="kpi-card kpi-card--primary card stat civic-kpi civic-kpi-primary {{ !($filters['status'] ?? '') ? 'active-kpi' : '' }}" href="{{ route('citizen.dashboard') }}" @if(!($filters['status'] ?? '')) aria-current="page" @endif>
        <div class="civic-kpi-copy">
          <div class="lbl civic-kpi-label">My Concerns</div><div class="num civic-kpi-value">{{ $stats['total'] }}</div>
        </div>
        <span class="civic-kpi-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M7 3h8l4 4v18H5V3h2Z"/><path d="M9 9h6M9 13h6M9 17h4"/></svg></span>
      </a>
      <a class="kpi-card card stat civic-kpi civic-kpi-secondary {{ ($filters['status'] ?? '') === 'under_review' ? 'active-kpi' : '' }}" href="{{ route('citizen.dashboard', ['status' => 'under_review']) }}" @if(($filters['status'] ?? '') === 'under_review') aria-current="page" @endif>
        <div class="civic-kpi-copy">
          <div class="lbl civic-kpi-label">Under Review</div><div class="num civic-kpi-value">{{ $stats['under_review'] }}</div>
        </div>
        <span class="civic-kpi-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></span>
      </a>
      <a class="kpi-card card stat civic-kpi civic-kpi-secondary" href="{{ route('concerns.ordinances') }}">
        <div class="civic-kpi-copy">
          <div class="lbl civic-kpi-label">Ordinances</div><div class="num civic-kpi-value">{{ $ordinanceCount }}</div>
        </div>
        <span class="civic-kpi-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 4.5A2.5 2.5 0 0 1 6.5 2H20v18H6.5A2.5 2.5 0 0 0 4 22V4.5Z"/><path d="M4 18a2.5 2.5 0 0 1 2.5-2.5H20"/></svg></span>
      </a>
      <a class="kpi-card card stat civic-kpi civic-kpi-secondary {{ ($filters['status'] ?? '') === 'resolved' ? 'active-kpi' : '' }}" href="{{ route('citizen.dashboard', ['status' => 'resolved']) }}" @if(($filters['status'] ?? '') === 'resolved') aria-current="page" @endif>
        <div class="civic-kpi-copy">
          <div class="lbl civic-kpi-label">Resolved</div><div class="num civic-kpi-value">{{ $stats['resolved'] }}</div>
        </div>
        <span class="civic-kpi-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="m8 12 2.5 2.5L16 9"/></svg></span>
      </a>
    </div>
  </section>

  <section class="card dashboard-recent" id="recent-concerns" aria-labelledby="recent-concerns-title">
    <div class="card-head">
      <div>
        <p class="dashboard-eyebrow">Report history</p>
        <h2 id="recent-concerns-title">{{ $filtered ? 'Search results' : 'My recent submissions' }}</h2>
      </div>
      <a class="btn mobile-desktop-submit-link" href="{{ route('concerns.create') }}">Submit another concern</a>
    </div>

    <details class="mobile-filter-toggle" open>
      <summary>Filter &amp; Search</summary>
      <div class="mobile-filter-content">
        <form class="filters" method="GET" action="{{ route('citizen.dashboard') }}">
          <label for="concern-search">Search
            <input id="concern-search" type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Reference, barangay or keywords">
          </label>
          <label for="concern-category">Category
            <select class="form-select" id="concern-category" name="category">
              <option value="">All categories</option>
              @foreach($cats as $key => $c)
                @if($c['selectable'] ?? true)<option value="{{ $key }}" @selected(($filters['category'] ?? '') === $key)>{{ $c['label'] }}</option>@endif
              @endforeach
            </select>
          </label>
          <label for="concern-status">Status
            <select class="form-select" id="concern-status" name="status">
              <option value="">All statuses</option>
              <option value="under_review" @selected(($filters['status'] ?? '') === 'under_review')>Under Review</option>
              <option value="reviewed" @selected(($filters['status'] ?? '') === 'reviewed')>Reviewed</option>
              <option value="resolved" @selected(($filters['status'] ?? '') === 'resolved')>Resolved</option>
            </select>
          </label>
          <label for="concern-barangay">Barangay
            <select class="form-select" id="concern-barangay" name="barangay">
              <option value="">All barangays</option>
              @foreach(config('concerns.barangays') as $b)
                <option value="{{ $b }}" @selected(($filters['barangay'] ?? '') === $b)>{{ $b }}</option>
              @endforeach
            </select>
          </label>
          <div class="btns">
            <button type="submit" class="btn primary">Filter</button>
            @if($filtered)<a class="btn" href="{{ route('citizen.dashboard') }}">Reset</a>@endif
          </div>
        </form>
      </div>
    </details>

    @if($recent->isEmpty())
      <div class="dashboard-empty-state" role="status">
        <span class="dashboard-empty-icon" aria-hidden="true">+</span>
        <h3>{{ $filtered ? 'No matching concerns' : 'No concerns yet' }}</h3>
        <p>{{ $filtered ? 'Try adjusting or resetting your filters.' : 'When you submit a concern, its status and updates will appear here.' }}</p>
        @unless($filtered)<a class="btn primary" href="{{ route('concerns.create') }}">Submit your first concern</a>@endunless
      </div>
    @else
      @if($filtered)<div class="hint" style="margin:10px 0 0">{{ $recent->total() }} {{ \Illuminate\Support\Str::plural('concern', $recent->total()) }} found</div>@endif
      <div class="table-wrap mobile-desktop-table">
        <table class="dtable responsive-table concern-list-table" data-sortable>
          <caption>My concerns</caption>
          <colgroup><col style="width:20%"><col style="width:42%"><col style="width:18%"><col style="width:20%"></colgroup>
          <thead><tr><th scope="col" data-sort-type="text">REFERENCE &amp; DATE</th><th scope="col" data-sort-type="text">CONCERN &amp; CATEGORY</th><th scope="col" data-sort-type="text">ACTION</th><th scope="col" data-sort-type="text">LOCATION</th></tr></thead>
          <tbody>
          @foreach($recent as $c)
            @php
              $categoryLabels = collect($c->categoryKeys())->map(fn ($key) => $cats[$key]['label'] ?? ucfirst($key))->implode(' · ');
              $action = match ($c->decision) {
                'confirmed' => ['Approved', 'green'],
                'rejected' => ['Disapproved', 'red'],
                'unmatched' => ['Unmatched', 'gray'],
                default => ['Pending review', 'review'],
              };
            @endphp
            <tr class="clickable" data-href="{{ route('concerns.status', ['ref' => $c->reference]) }}">
              <td data-label="REFERENCE &amp; DATE" data-sort="{{ $c->reference }}">
                <a class="ref-link concern-list-reference" href="{{ route('concerns.status', ['ref' => $c->reference]) }}">{{ $c->reference }}</a>
                <span class="concern-list-date">{{ $c->submitted_at->format('d M Y') }}</span>
              </td>
              <td data-label="CONCERN &amp; CATEGORY" data-sort="{{ $c->description }}">
                <span class="concern-list-description">{{ \Illuminate\Support\Str::limit($c->description, 180) }}</span>
                <span class="concern-category-tag" title="{{ $categoryLabels }}">{{ $categoryLabels }}</span>
              </td>
              <td data-label="ACTION" data-sort="{{ $action[0] }}">
                <span class="badge {{ $action[1] }} concern-list-action">{{ $action[0] }}</span>
                <a class="concern-list-review" href="{{ route('concerns.status', ['ref' => $c->reference]) }}">Review</a>
              </td>
              <td data-label="LOCATION" data-sort="{{ $c->barangay }}">
                <span class="concern-list-location">{{ $c->barangay }}</span>
                <span class="concern-list-reporter">Reporter: {{ $c->registered_barangay ?: ($c->user?->barangay?->name ?: 'Not recorded') }}</span>
              </td>
            </tr>
          @endforeach
          </tbody>
        </table>
      </div>

      <div class="mobile-card-list mobile-concern-cards">
        @foreach($recent as $c)
          @php
            $categoryLabels = collect($c->categoryKeys())->map(fn ($key) => $cats[$key]['label'] ?? ucfirst($key))->implode(' · ');
            $action = match ($c->decision) {
              'confirmed' => ['Approved', 'green'],
              'rejected' => ['Disapproved', 'red'],
              'unmatched' => ['Unmatched', 'gray'],
              default => ['Pending review', 'review'],
            };
          @endphp
          <a class="mobile-record-card mobile-concern-card" href="{{ route('concerns.status', ['ref' => $c->reference]) }}" aria-label="View concern {{ $c->reference }}">
            <div class="mobile-record-card-top">
              <strong class="mobile-record-reference">{{ $c->reference }}</strong>
              <span class="badge {{ $action[1] }}">{{ $action[0] }}</span>
            </div>
            <p class="mobile-record-summary">{{ \Illuminate\Support\Str::limit($c->description, 150) }}</p>
            <span class="concern-category-tag" title="{{ $categoryLabels }}">{{ $categoryLabels }}</span>
            <div class="mobile-record-card-meta">
              <span>{{ $c->barangay }}</span>
              <span>{{ $c->submitted_at->format('d M Y') }}</span>
            </div>
            <span class="concern-list-reporter">Reporter: {{ $c->registered_barangay ?: ($c->user?->barangay?->name ?: 'Not recorded') }}</span>
          </a>
        @endforeach
      </div>

      @if($recent->hasPages())
        <div class="pager">
          @if($recent->onFirstPage())<span>Previous</span>@else<a href="{{ $recent->previousPageUrl() }}">Previous</a>@endif
          <span class="muted">Page {{ $recent->currentPage() }} of {{ $recent->lastPage() }}</span>
          @if($recent->hasMorePages())<a href="{{ $recent->nextPageUrl() }}">Next</a>@else<span>Next</span>@endif
        </div>
      @endif
      <div class="hint" style="margin-top:12px">Select a reference number to see its full progress.</div>
    @endif
  </section>
</div>
@endsection
