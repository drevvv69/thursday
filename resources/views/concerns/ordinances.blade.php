@extends('layouts.citizen')
@section('title','Ordinances')
@section('content')
@php $cats=config('concerns.categories'); @endphp
<h1>Ordinances</h1>
<p class="lead">Browse active, amended, and pending effectivity ordinances, their authors, and PDF files. These records are not legal advice.</p>
<details class="mobile-filter-toggle" open>
  <summary>Filter &amp; Search</summary>
  <div class="mobile-filter-content">
    <x-table-toolbar class="citizen-ordinance-toolbar">
    <x-slot:filters>
    <form class="card filters citizen-ordinance-filters ordinance-standard-filters" method="GET">
      <div><label for="citizen-ordinance-search">Search</label><input id="citizen-ordinance-search" type="search" name="q" value="{{ $filters['q'] }}" placeholder="Search ordinance number or title"></div>
      <div><label for="citizen-ordinance-year">Fiscal year</label><select class="form-select" id="citizen-ordinance-year" name="fiscal_year"><option value="">All fiscal years</option>@foreach($fiscalYears as $year)<option value="{{ $year }}" @selected($filters['fiscal_year'] === (string) $year)>{{ $year }}</option>@endforeach</select></div>
      <div><label for="citizen-ordinance-member">SB member</label><select class="form-select" id="citizen-ordinance-member" name="member_id"><option value="">All SB members</option>@foreach($members as $member)<option value="{{ $member->id }}" @selected($filters['member_id'] === (string) $member->id)>{{ $member->name }}</option>@endforeach</select></div>
      <div><label for="citizen-ordinance-category">Category</label><select class="form-select" id="citizen-ordinance-category" name="category"><option value="">All categories</option>@foreach($categories as $category)<option value="{{ $category }}" @selected($filters['category']===$category)>{{ $cats[$category]['label'] ?? $category }}</option>@endforeach</select></div>
      <div><label for="citizen-ordinance-status">Status</label><select class="form-select" id="citizen-ordinance-status" name="status"><option value="">All statuses</option>@foreach(\App\Models\Ordinance::CITIZEN_STATUSES as $status)<option value="{{ $status }}" @selected($filters['status'] === $status)>{{ $status }}</option>@endforeach</select></div>
      <div class="btns"><button type="submit" class="btn primary">Filter</button><a href="{{ route('concerns.ordinances') }}" class="btn">Reset</a></div>
    </form>
    </x-slot:filters>
    </x-table-toolbar>
  </div>
</details>
<section class="card citizen-ordinance-register">
  <div class="ordinance-register-heading">
    <x-page-header title="Ordinance register" subtitle="Publicly available municipal ordinances." />
    <x-data-toolbar :count="$ordinances->total().' ordinances'" />
  </div>
  <div class="citizen-ordinance-grid">
    @forelse($ordinances as $ordinance)
      <article class="citizen-ordinance-card">
        <div class="citizen-ordinance-card-head">
          <h2>{{ strtoupper($ordinance->number) }}</h2>
          <div class="citizen-ordinance-card-date">
            <span>Date Approved</span>
            <strong>{{ $ordinance->enacted_on?->format('d M Y') ?? 'Not recorded' }}</strong>
          </div>
        </div>
        <div class="citizen-ordinance-card-badges">
          <span class="chip {{ $cats[$ordinance->category]['cls'] ?? 'other' }}">{{ $ordinance->categoryDisplayName() }}</span>
          <span class="badge {{ $ordinance->statusClass() }}">{{ $ordinance->status }}</span>
        </div>
        <h3 class="citizen-ordinance-card-title" title="{{ $ordinance->title }}">{{ $ordinance->title }}</h3>
        <a class="citizen-ordinance-card-action" href="{{ route('concerns.ordinance', $ordinance) }}">Read More</a>
      </article>
    @empty
      <p class="citizen-ordinance-grid-empty">No ordinances match your filters.</p>
    @endforelse
  </div>
  @if($ordinances->hasPages())
    <nav class="ordinance-pagination" aria-label="Ordinance pages">
      <span class="muted small">Page {{ $ordinances->currentPage() }} of {{ $ordinances->lastPage() }}</span>
      <div class="ordinance-pagination-actions">
        @if($ordinances->previousPageUrl())
          <a class="btn ordinance-page-button" href="{{ $ordinances->previousPageUrl() }}" rel="prev">Previous</a>
        @else
          <span class="btn ordinance-page-button" aria-disabled="true">Previous</span>
        @endif
        @if($ordinances->nextPageUrl())
          <a class="btn ordinance-page-button" href="{{ $ordinances->nextPageUrl() }}" rel="next">Next</a>
        @else
          <span class="btn ordinance-page-button" aria-disabled="true">Next</span>
        @endif
      </div>
    </nav>
  @endif
</section>
@endsection
