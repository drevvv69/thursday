{{-- Ordinance register: search, filters, the list, and a pop-up form to add a new ordinance. --}}
@extends('layouts.staff')
@section('title', auth()->user()->isEnvironmentCommitteeMember() ? 'Environmental Ordinances' : 'Ordinances')
@section('heading', auth()->user()->isEnvironmentCommitteeMember() ? 'Environmental Ordinances' : 'Ordinances')
@section('lead', auth()->user()->isStaff()
  ? 'Encode, manage, and maintain official municipal ordinances in the register.'
  : 'Browse enacted municipal ordinances and review system-generated concern recommendations across every category.')
@section('crumb', auth()->user()->isEnvironmentCommitteeMember() ? 'Environmental Ordinances' : 'Ordinances')

@section('heading-actions')
  @if(auth()->user()->isStaff())
    <button class="btn primary" type="button" data-open="newOrd">+ New ordinance</button>
  @endif
@endsection

@section('content')
@php
  $cats = config('concerns.categories');
  $publisherError = $errors->first('published_by') ?: $errors->first('published_by.*');
  $selectedPublishers = collect(old('published_by', []))->map(fn ($id) => (string) $id)->all();
  $keywordRows = old('keywords', [['keyword' => '', 'word_type' => '']]);
  $keywordErrors = collect($errors->getBag('default')->getMessages())
    ->filter(fn ($messages, $key) => $key === 'keywords' || str_starts_with($key, 'keywords.'))
    ->flatten()
    ->values();
@endphp
@if(\App\Models\Ordinance::where('number', 'like', 'Demo Ordinance%')->exists())
  <div class="callout amber mb"><b>Demo data</b>Ordinances named "Demo Ordinance" are sample text for testing. They are not official records of the municipality.</div>
@endif

<details class="mobile-filter-toggle" open>
  <summary>Filter &amp; Search</summary>
  <div class="mobile-filter-content">
    <form class="filters sb-filter-bar card ordinance-standard-filters" method="GET" action="{{ route('staff.ordinances.index') }}">
      <div><label for="fq">Search</label><input type="search" id="fq" name="q" value="{{ $filters['q'] }}" placeholder="Number or title"></div>
      <div><label for="fy">Fiscal year</label>
        <select class="form-select" id="fy" name="fiscal_year"><option value="">All fiscal years</option>
          @foreach($fiscalYears as $year)<option value="{{ $year }}" @selected($filters['fiscal_year'] === (string) $year)>{{ $year }}</option>@endforeach
        </select></div>
      <div><label for="fp">SB member</label>
        <select class="form-select" id="fp" name="published_by"><option value="">All SB members</option>
          @foreach($publishers as $name)<option value="{{ $name }}" @selected($filters['published_by'] === $name)>{{ $name }}</option>@endforeach
        </select></div>
      <div><label for="fc">Category</label>
        <select class="form-select" id="fc" name="category"><option value="">All categories</option>
          @foreach($cats as $k => $c)@if(($c['selectable'] ?? true) || $k === 'other')<option value="{{ $k }}" @selected($filters['category'] === $k)>{{ $c['label'] }}</option>@endif @endforeach
        </select></div>
      <div><label for="fs">Status</label>
        <select class="form-select" id="fs" name="status"><option value="">All statuses</option>
          @foreach(\App\Models\Ordinance::STATUSES as $s)<option @selected($filters['status'] === $s)>{{ $s }}</option>@endforeach
        </select></div>
      <div class="btns"><button class="btn primary" type="submit">Filter</button><a class="btn" href="{{ route('staff.ordinances.index') }}">Reset</a></div>
    </form>
  </div>
</details>

<section class="card flush mb">
  <div class="table-card-header ordinance-register-heading">
    <x-page-header title="Ordinance register" subtitle="Showing {{ $ordinances->firstItem() ?? 0 }}–{{ $ordinances->lastItem() ?? 0 }} of {{ $ordinances->total() }} ordinances." />
    <x-data-toolbar :count="$ordinances->total().' ordinances'" />
  </div>
  <div class="staff-ordinance-grid victoria-table">
    @forelse($ordinances as $o)
      <article class="staff-ordinance-card">
        <div class="staff-ordinance-card-head">
          <h2>{{ strtoupper($o->number) }}</h2>
          <div class="staff-ordinance-card-date">
            <span>Date Approved</span>
            <strong class="victoria-date">{{ $o->enacted_on?->format('d M Y') ?? 'Not recorded' }}</strong>
          </div>
        </div>
        <div class="staff-ordinance-card-badges">
          <span class="chip {{ $cats[$o->category]['cls'] ?? 'other' }}">{{ $o->categoryDisplayName() }}</span>
          <span class="badge table-status-badge victoria-status victoria-status-badge {{ $o->statusClass() }}{{ $o->status === 'Pending effectivity' ? ' is-pending-effectivity' : '' }}">{{ $o->status }}</span>
        </div>
        <h3 class="staff-ordinance-card-title" title="{{ $o->title }}">{{ $o->title }}</h3>
        <a class="staff-ordinance-card-action" href="{{ route('staff.ordinances.show', $o) }}">Read More</a>
      </article>
    @empty
      <p class="staff-ordinance-grid-empty">No ordinances match your filters.</p>
    @endforelse
  </div>
  @if($ordinances->hasPages())
    <nav class="ordinance-pagination" aria-label="Ordinance pages">
      <span class="muted small">Page {{ $ordinances->currentPage() }} of {{ $ordinances->lastPage() }}</span>
      <div class="row gap">
        @if($ordinances->previousPageUrl())
          <a class="btn small-btn" href="{{ $ordinances->previousPageUrl() }}" rel="prev">Previous</a>
        @else
          <span class="btn small-btn off" aria-disabled="true">Previous</span>
        @endif
        @if($ordinances->nextPageUrl())
          <a class="btn small-btn" href="{{ $ordinances->nextPageUrl() }}" rel="next">Next</a>
        @else
          <span class="btn small-btn off" aria-disabled="true">Next</span>
        @endif
      </div>
    </nav>
  @endif
</section>

@endsection

@push('modals')
@if(auth()->user()->isStaff())
{{-- New ordinance pop-up (reopens by itself if something was not accepted) --}}
<div class="modal-back {{ $errors->hasAny(['number', 'title', 'enacted_on', 'published_by', 'published_by.*', 'category', 'file']) || $keywordErrors->isNotEmpty() || request()->boolean('create') ? 'open' : '' }}" id="newOrd" role="dialog" aria-modal="true" aria-labelledby="nTitle">
  <form class="modal ordinance-form-grid ordinance-new-modal" method="POST" action="{{ route('staff.ordinances.store') }}" enctype="multipart/form-data">
    @csrf
    <div class="modal-head ordinance-form-span-two"><h2 id="nTitle">New ordinance</h2><button type="button" data-close aria-label="Close">×</button></div>
    <div class="ordinance-form-field">
      <label for="nNo">Ordinance number *</label>
      <input type="text" id="nNo" name="number" value="{{ old('number') }}" maxlength="40" placeholder="e.g. Ordinance No. 2026-003" class="{{ $errors->has('number') ? 'invalid' : '' }}" @if($errors->has('number')) aria-invalid="true" aria-describedby="nNoError" @endif>
      @error('number')<div class="error show" id="nNoError" role="alert">{{ $message }}</div>@enderror
    </div>
    <div class="ordinance-form-field">
      <label for="nEnacted">Date enacted (used for fiscal-year filters)</label>
      <input type="date" id="nEnacted" name="enacted_on" value="{{ old('enacted_on') }}" class="{{ $errors->has('enacted_on') ? 'invalid' : '' }}" @if($errors->has('enacted_on')) aria-invalid="true" aria-describedby="nEnactedError" @endif>
      @error('enacted_on')<div class="error show" id="nEnactedError" role="alert">{{ $message }}</div>@enderror
    </div>
    <div class="ordinance-form-field ordinance-form-span-two">
      <label for="nTitleIn">Title *</label>
      <textarea id="nTitleIn" class="ordinance-title-input {{ $errors->has('title') ? 'invalid' : '' }}" name="title" rows="3" maxlength="300" placeholder="Enter the full ordinance title" @if($errors->has('title')) aria-invalid="true" aria-describedby="nTitleError" @endif>{{ old('title') }}</textarea>
      @error('title')<div class="error show" id="nTitleError" role="alert">{{ $message }}</div>@enderror
    </div>

    <div class="ordinance-form-field ordinance-form-span-two">
      <fieldset id="nPublisher" class="ordinance-author-picker {{ $publisherError ? 'invalid' : '' }}" aria-describedby="nPublisherHint{{ $publisherError ? ' nPublisherError' : '' }}" aria-required="true">
        <legend>Authors / published by *</legend>
        @forelse($sbMembers as $member)
          <label class="ordinance-author-option" for="nPublisher-{{ $member->id }}">
            <input id="nPublisher-{{ $member->id }}" type="checkbox" name="published_by[]" value="{{ $member->id }}" @checked(in_array((string) $member->id, $selectedPublishers, true))>
            <span>{{ $member->name }}@if(! $member->is_active)<small>{{ ucfirst($member->status ?: 'inactive') }}</small>@endif</span>
          </label>
        @empty
          <p class="muted small">No SB member accounts are available.</p>
        @endforelse
      </fieldset>
      <p class="hint" id="nPublisherHint">Choose all SB member accounts who authored this ordinance.</p>
      @if($publisherError)<div class="error show" id="nPublisherError" role="alert">{{ $publisherError }}</div>@endif
    </div>

    <div class="ordinance-form-field">
      <label for="nCat">Category</label>
      <select id="nCat" name="category" class="form-select {{ $errors->has('category') ? 'invalid' : '' }}" @if($errors->has('category')) aria-invalid="true" aria-describedby="nCatError" @endif>@foreach($cats as $k => $c)@if($c['selectable'] ?? true)<option value="{{ $k }}" @selected(old('category') === $k)>{{ $c['label'] }}</option>@endif @endforeach</select>
      @error('category')<div class="error show" id="nCatError" role="alert">{{ $message }}</div>@enderror
    </div>
    <div class="ordinance-form-field ordinance-form-span-two">
      @include('staff.ordinances.partials.keyword-editor', ['fieldPrefix' => 'n', 'keywordRows' => $keywordRows, 'keywordErrors' => $keywordErrors, 'requiredEntries' => true])
    </div>

    <div class="ordinance-form-field ordinance-form-span-two">
      <label for="nFile">Ordinance Document (PDF or Word) *</label>
      <div class="ordinance-file-control" data-file-picker>
        <div class="ordinance-file-row">
          <input type="file" id="nFile" name="file" accept=".pdf,.doc,.docx,application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document" required class="{{ $errors->has('file') ? 'invalid' : '' }}" @if($errors->has('file')) aria-invalid="true" aria-describedby="nFileError" @endif data-file-input>
          <button class="btn small-btn ordinance-file-clear" type="button" data-file-clear hidden>Remove selected file</button>
        </div>
        <p class="hint ordinance-file-hint" data-file-status aria-live="polite">Choose a PDF or Word file (.pdf, .doc, .docx) up to 20 MB.</p>
      </div>
      @error('file')<div class="error show" id="nFileError" role="alert">{{ $message }}</div>@enderror
    </div>

    <p class="muted small ordinance-form-note ordinance-form-span-two">Submitted ordinances are saved as <b>Active</b>. You can edit an ordinance afterward to set it to Pending effectivity, Amended, or Inactive.</p>
    <div class="modal-actions ordinance-form-span-two">
      <button class="btn" type="button" data-close>Cancel</button>
      <button class="btn primary" type="submit">Save ordinance</button>
    </div>
  </form>
</div>
@endif
@endpush
