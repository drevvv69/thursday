@extends('layouts.citizen')
@section('title','Ordinances')
@section('content')
@php $cats=config('concerns.categories'); @endphp
<h1>Ordinances</h1>
<p class="lead">Browse active, amended, and pending effectivity ordinances, their authors, and PDF files. These records are not legal advice.</p>
<details class="mobile-filter-toggle" open>
  <summary>Filter &amp; Search</summary>
  <div class="mobile-filter-content">
    <form class="card filters citizen-ordinance-filters ordinance-standard-filters" method="GET">
      <div><label for="citizen-ordinance-search">Search</label><input id="citizen-ordinance-search" type="search" name="q" value="{{ $filters['q'] }}" placeholder="Search ordinance number or title"></div>
      <div><label for="citizen-ordinance-year">Fiscal year</label><select id="citizen-ordinance-year" name="fiscal_year"><option value="">All fiscal years</option>@foreach($fiscalYears as $year)<option value="{{ $year }}" @selected($filters['fiscal_year'] === (string) $year)>{{ $year }}</option>@endforeach</select></div>
      <div><label for="citizen-ordinance-member">SB member</label><select id="citizen-ordinance-member" name="published_by"><option value="">All SB members</option>@foreach($publishers as $name)<option value="{{ $name }}" @selected($filters['published_by'] === $name)>{{ $name }}</option>@endforeach</select></div>
      <div><label for="citizen-ordinance-category">Category</label><select id="citizen-ordinance-category" name="category"><option value="">All categories</option>@foreach($cats as $key=>$cat)@if($cat['selectable'] ?? true)<option value="{{ $key }}" @selected($filters['category']===$key)>{{ $cat['label'] }}</option>@endif @endforeach</select></div>
      <div><label for="citizen-ordinance-status">Status</label><select id="citizen-ordinance-status" name="status"><option value="">All statuses</option>@foreach(\App\Models\Ordinance::CITIZEN_STATUSES as $status)<option value="{{ $status }}" @selected($filters['status'] === $status)>{{ $status }}</option>@endforeach</select></div>
      <div class="btns"><button type="submit" class="btn primary">Filter</button><a href="{{ route('concerns.ordinances') }}" class="btn">Reset</a></div>
    </form>
  </div>
</details>
<section class="card citizen-ordinance-register">
  <div class="ordinance-register-heading">
    <h2>Ordinance register</h2>
    <p class="muted small">Showing {{ $ordinances->firstItem() ?? 0 }}–{{ $ordinances->lastItem() ?? 0 }} of {{ $ordinances->total() }} ordinances</p>
  </div>
  <div class="table-wrap mobile-desktop-table">
    <table class="dtable citizen-ordinance-register-table">
      <colgroup>
        <col class="ordinance-number-column">
        <col class="ordinance-title-column">
        <col class="ordinance-year-column">
        <col class="ordinance-category-column">
        <col class="ordinance-status-column">
      </colgroup>
      <thead><tr><th class="ordinance-number-cell" scope="col">Ordinance no.</th><th scope="col">Title</th><th scope="col">Fiscal year</th><th scope="col">Category</th><th scope="col">Status</th></tr></thead>
      <tbody>
      @forelse($ordinances as $ordinance)
        <tr class="clickable" data-href="{{ route('concerns.ordinance', $ordinance) }}">
          <td class="ordinance-number-cell"><a class="ref-link" href="{{ route('concerns.ordinance', $ordinance) }}"><b>{{ $ordinance->number }}</b></a></td>
          <td><div class="ordinance-register-title">{{ $ordinance->title }}</div></td>
          <td>{{ $ordinance->enacted_on?->format('Y') ?? 'Not recorded' }}</td>
          <td><div class="chips"><span class="chip {{ $cats[$ordinance->category]['cls'] ?? 'other' }}">{{ $cats[$ordinance->category]['label'] ?? $ordinance->category }}</span></div></td>
          <td><span class="badge {{ $ordinance->statusClass() }}">{{ $ordinance->status }}</span></td>
        </tr>
      @empty
        <tr><td colspan="5" class="empty">No ordinances match your filters.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
  <div class="mobile-card-list mobile-ordinance-cards">
    @forelse($ordinances as $ordinance)
      <a class="mobile-record-card mobile-ordinance-card" href="{{ route('concerns.ordinance', $ordinance) }}">
        <div class="mobile-record-card-top">
          <strong class="mobile-record-reference">{{ $ordinance->number }}</strong>
          <span class="badge {{ $ordinance->statusClass() }}">{{ $ordinance->status }}</span>
        </div>
        <h3 class="mobile-record-card-title">{{ $ordinance->title }}</h3>
        <div class="mobile-record-card-meta">
          <span class="chip {{ $cats[$ordinance->category]['cls'] ?? 'other' }}">{{ $cats[$ordinance->category]['label'] ?? $ordinance->category }}</span>
          <span>FY {{ $ordinance->enacted_on?->format('Y') ?? 'Not recorded' }}</span>
        </div>
        <span class="mobile-record-card-byline">Published by {{ $ordinance->published_by ?: 'Not recorded' }}</span>
      </a>
    @empty
      <p class="mobile-card-empty">No ordinances match your filters.</p>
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
