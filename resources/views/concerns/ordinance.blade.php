@extends('layouts.citizen')
@section('title','Ordinance Detail')
@section('crumb', $ordinance->number)
@section('crumb-parent', 'Ordinances')
@section('crumb-parent-url', route('concerns.ordinances'))
@section('back-url', route('concerns.ordinances'))
@section('back-label', 'Back to ordinances')
@section('content')
@php
  $cats = config('concerns.categories');
  $sections = $ordinance->sections ?? [];
  $summary = trim((string) $ordinance->summary);
  if ($summary === '') {
      $summary = trim((string) data_get($sections, '0.text', ''));
  }
  if ($summary === '') {
      $summary = 'No summary has been added for this ordinance.';
  }
@endphp

<article class="ordinance-document citizen-ordinance-detail">
  <header class="ordinance-record-head">
    <h1>{{ $ordinance->number }}</h1>
    <div class="ordinance-record-meta">
      <span>Date enacted</span>
      <strong>{{ $ordinance->enacted_on?->format('j F Y') ?? 'Not recorded' }}</strong>
    </div>
  </header>

  @if(str_starts_with($ordinance->number, 'Demo Ordinance'))
    <div class="citizen-ordinance-demo"><b>Demo data</b>This record is sample content, not an official municipal record.</div>
  @endif

  <div class="ordinance-overview">
    <section class="ordinance-primary-details">
      <div class="ordinance-detail-label">Ordinance title</div>
      <h2>{{ $ordinance->title }}</h2>
      <dl class="ordinance-meta-list">
        <div><dt>Category</dt><dd><span class="chip {{ $cats[$ordinance->category]['cls'] ?? 'other' }}">{{ $cats[$ordinance->category]['label'] ?? $ordinance->category }}</span></dd></div>
        <div><dt>Status</dt><dd><span class="badge {{ $ordinance->statusClass() }}">{{ $ordinance->status }}</span></dd></div>
        <div><dt>Fiscal year</dt><dd>{{ $ordinance->enacted_on?->format('Y') ?? 'Not recorded' }}</dd></div>
        <div><dt>Published by</dt><dd>{{ $ordinance->published_by ?: 'Not recorded' }}</dd></div>
      </dl>
    </section>

    <section class="ordinance-summary">
      <div class="ordinance-detail-label">Summary</div>
      <p>{{ \Illuminate\Support\Str::limit($summary, 380) }}</p>
      <a class="ordinance-download" href="{{ route('ordinances.preview', $ordinance) }}" target="_blank" rel="noopener">
        <span aria-hidden="true">↓</span> Open PDF
      </a>
    </section>
  </div>

  <section class="ordinance-pdf-preview" aria-labelledby="ordinancePdfTitle">
    <div class="ordinance-pdf-heading">
      <h2 id="ordinancePdfTitle">Ordinance PDF</h2>
      @unless($fileAvailable)
        <span class="ordinance-preview-note">Preview generated from the saved ordinance text.</span>
      @endunless
    </div>
    <iframe
      class="ordinance-pdf-frame"
      src="{{ route('ordinances.preview', $ordinance) }}#toolbar=0&navpanes=0&view=FitH"
      title="PDF preview of {{ $ordinance->number }}"
      loading="lazy"
    ></iframe>
  </section>
</article>
@endsection
