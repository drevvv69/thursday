@extends('layouts.citizen')
@section('title', 'Track a concern')
@section('crumb', 'Track a concern')

@section('content')
<section class="card dashboard-recent guest-public-tracker" aria-labelledby="guest-tracker-title">
  <div class="card-head">
    <div>
      <p class="dashboard-eyebrow">Public concern list</p>
      <h1 id="guest-tracker-title">Track a concern</h1>
      <p class="guest-public-tracker-intro">Follow community concern progress by category, barangay, and status.</p>
    </div>
    <span class="muted small">{{ $recentConcerns->total() }} public concerns</span>
  </div>

  <div class="guest-public-privacy-note" role="note">
    Public rows do not show reporter names, report references, descriptions, or street addresses. Sign in to view the full progress of reports you own.
  </div>

  @if($recentConcerns->isEmpty())
    <div class="dashboard-empty-state" role="status">
      <h2>No public concerns yet</h2>
      <p>Community concern updates will appear here when reports are recorded.</p>
    </div>
  @else
    <div class="table-wrap">
      <table class="dtable responsive-table guest-public-table">
        <caption>Public concern tracker</caption>
        <thead>
          <tr>
            <th scope="col">CONCERN TYPE</th>
            <th scope="col">BARANGAY</th>
            <th scope="col">REPORTED</th>
            <th scope="col">STATUS</th>
          </tr>
        </thead>
        <tbody>
          @foreach($recentConcerns as $concern)
            @include('guest.partials.concern-row', ['concern' => $concern])
          @endforeach
        </tbody>
      </table>
    </div>

    @if($recentConcerns->hasPages())
      <div class="pager">
        @if($recentConcerns->onFirstPage())<span>Previous</span>@else<a href="{{ $recentConcerns->previousPageUrl() }}">Previous</a>@endif
        <span class="muted">Page {{ $recentConcerns->currentPage() }} of {{ $recentConcerns->lastPage() }}</span>
        @if($recentConcerns->hasMorePages())<a href="{{ $recentConcerns->nextPageUrl() }}">Next</a>@else<span>Next</span>@endif
      </div>
    @endif
  @endif
</section>
@endsection
