@extends('layouts.citizen')
@section('title', 'Similar Concern')
@section('crumb', 'Similar concern')
@section('crumb-parent', 'Submit a concern')
@section('crumb-parent-url', route('concerns.create'))
@section('back-url', route('concerns.create'))
@section('back-label', 'Back to submit concern')

@push('head')
<link rel="stylesheet" href="{{ asset('css/concern-workflow.css') }}">
@endpush

@section('content')
@php
    $categoryConfig = config('concerns.categories');
    $draftCategories = collect($draft['categories'] ?? [])
        ->map(fn ($key) => $categoryConfig[$key]['label'] ?? ucfirst(str_replace('_', ' ', $key)))
        ->filter()
        ->values();
    $masterCategories = collect($concern->categoryKeys())
        ->map(fn ($key) => $categoryConfig[$key]['label'] ?? ucfirst(str_replace('_', ' ', $key)))
        ->filter()
        ->values();
    $reportedAt = $concern->submitted_at ?? $concern->created_at;
    $reportedAtLocal = $reportedAt?->timezone('Asia/Manila');
    $reportedRelative = $reportedAtLocal?->diffForHumans();
    $masterLocation = collect([
        $concern->location,
        $concern->barangay ? 'Barangay '.$concern->barangay : null,
    ])->filter(fn ($value) => filled($value))->implode(', ');
    $draftLocationParts = collect([
        $draft['location'] ?? null,
        $draft['barangay'] ?? null,
    ])->filter(fn ($value) => filled($value))->unique()->values();
    if ($draftLocationParts->isNotEmpty()) {
        $draftLocationParts->push('Victoria');
    }
    $draftLocation = $draftLocationParts->implode(', ');
    $masterStatus = $concern->triage_status === 'in_progress' ? 'In Progress' : 'Pending review';
@endphp

<div class="similar-concern-page">
  <header class="similar-concern-header">
    <h1 id="similarConcernTitle">A similar active report was found</h1>
    <p>Compare your report with the active ticket below. Linking adds your report to this issue so staff can address the community need together—you will still receive tracking updates.</p>
  </header>

  @error('duplicate')
    <div class="error show similar-concern-error" role="alert">{{ $message }}</div>
  @enderror

  <div class="similar-comparison-grid" role="group" aria-labelledby="similarConcernTitle">
    <section class="similar-report-card" aria-labelledby="yourReportTitle">
      <header class="similar-report-card-header">
        <div>
          <p class="similar-eyebrow">Your report</p>
          <h2 id="yourReportTitle">{{ ($draft['title'] ?? null) ?: 'Concern report' }}</h2>
        </div>
        <span class="similar-draft-badge">Draft</span>
      </header>

      <dl class="similar-report-details">
        <div>
          <dt>Category</dt>
          <dd>{{ $draftCategories->isNotEmpty() ? $draftCategories->implode(', ') : 'Not specified' }}</dd>
        </div>
        <div>
          <dt>Location</dt>
          <dd>{{ $draftLocation ?: 'Not provided' }}</dd>
        </div>
        <div>
          <dt>Date</dt>
          <dd>Submitted just now</dd>
        </div>
        <div class="similar-detail-full">
          <dt>Description</dt>
          <dd><blockquote>“{{ $draft['concern'] }}”</blockquote></dd>
        </div>
        <div class="similar-detail-full">
          <dt>Photo</dt>
          <dd>
            @if($draftPhotoAvailable)
              <figure class="similar-photo-preview">
                <img src="{{ route('concerns.draft-photo') }}" alt="Photo attached to your draft: {{ $draft['photo_name'] ?? 'Uploaded photo' }}">
                <figcaption>{{ $draft['photo_name'] ?? 'Uploaded photo' }}</figcaption>
              </figure>
            @elseif(! empty($draft['photo_name']))
              <p class="similar-photo-fallback">The photo preview is unavailable: {{ $draft['photo_name'] }}</p>
            @else
              <p class="similar-photo-fallback">No photo was added to this report.</p>
            @endif
          </dd>
        </div>
      </dl>
    </section>

    <section class="similar-report-card similar-master-card" aria-labelledby="masterReportTitle">
      <header class="similar-report-card-header similar-master-card-header">
        <div>
          <p class="similar-eyebrow">Active community issue</p>
          <h2 id="masterReportTitle">Existing master report</h2>
        </div>
        <div class="similar-master-badges">
          <span class="similar-reference">{{ $concern->reference }}</span>
          <span class="similar-status-badge">{{ $masterStatus }} • Active</span>
        </div>
      </header>

      <dl class="similar-report-details">
        <div>
          <dt>Reported date</dt>
          <dd>
            @if($reportedAtLocal)
              {{ $reportedAtLocal->format('d M Y') }} <span class="similar-relative-date">({{ $reportedRelative }})</span>
            @else
              Date not recorded
            @endif
          </dd>
        </div>
        <div>
          <dt>Category</dt>
          <dd>{{ $masterCategories->isNotEmpty() ? $masterCategories->implode(', ') : 'Not specified' }}</dd>
        </div>
        <div class="similar-detail-full">
          <dt>Location</dt>
          <dd>{{ $masterLocation ?: 'Not provided' }}</dd>
        </div>
        <div class="similar-detail-full">
          <dt>Description</dt>
          <dd><blockquote>“{{ $concern->description }}”</blockquote></dd>
        </div>
        <div class="similar-detail-full">
          <dt>Assigned to</dt>
          <dd>{{ $concern->assigned_to ?: 'Not assigned yet' }}</dd>
        </div>
        <div class="similar-detail-full similar-recent-activity">
          <dt>Recent activity</dt>
          <dd>
            @if($recentActivity)
              <p>{{ $recentActivity->text }}</p>
              @if($recentActivity->created_at)
                <time datetime="{{ $recentActivity->created_at->toIso8601String() }}">{{ $recentActivity->created_at->timezone('Asia/Manila')->format('d M Y, h:i A') }}</time>
              @endif
            @else
              <p>No recent updates yet.</p>
            @endif
          </dd>
        </div>
      </dl>
    </section>
  </div>

  <div class="similar-action-grid" role="group" aria-label="Choose how to continue">
    <div class="similar-action-choice">
      <form method="POST" action="{{ route('concerns.store') }}">
        @csrf
        <input type="hidden" name="agree" value="1">
        <input type="hidden" name="duplicate_confirmed" value="1">
        <input type="hidden" name="duplicate_concern_id" value="{{ $concern->id }}">
        <button type="submit" class="btn similar-link-button" aria-describedby="similarLinkHelp">Link to Existing Master Report</button>
      </form>
      <p id="similarLinkHelp">Merge with this ticket. You'll still track updates and staff can prioritize faster.</p>
    </div>

    <div class="similar-action-choice">
      <form method="POST" action="{{ route('concerns.store') }}">
        @csrf
        <input type="hidden" name="agree" value="1">
        <input type="hidden" name="duplicate_different" value="1">
        <button type="submit" class="btn similar-new-button" aria-describedby="similarNewHelp">This is different — submit as a new ticket</button>
      </form>
      <p id="similarNewHelp">Create a separate ticket for a distinct issue.</p>
    </div>
  </div>
</div>
@endsection
