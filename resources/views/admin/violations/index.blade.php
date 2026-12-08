@extends('layouts.admin')
@section('title', 'Violations Archive')
@section('heading', 'Violations Archive')
@section('lead', 'Record and manage violation cases for municipal follow-up.')

@section('heading-actions')
  <button class="btn primary violation-create-button" type="button" data-open="createViolation">+ Record Violation</button>
@endsection

@push('head')
<style>
  .violation-toolbar{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:18px 20px}
  .violation-toolbar h2{margin:0;font-size:17px}
  .violation-count{white-space:nowrap}
  .violation-archive-card{padding:0;overflow:hidden}
  .violation-table-wrap{max-width:100%;overflow-x:auto;overscroll-behavior-x:contain}
  .role-main .violation-table{display:table;width:100%;max-width:none;table-layout:fixed;overflow:visible;white-space:normal}
  .role-main .violation-table th,.role-main .violation-table td{white-space:normal}
  .role-main .violation-table th{white-space:nowrap}
  .violation-table{width:100%;table-layout:fixed}
  .violation-table th,.violation-table td{vertical-align:top}
  .violation-table th{white-space:nowrap}
  .violation-table .col-reference{width:17%}
  .violation-table .col-violation{width:28%}
  .violation-table .col-user{width:12%}
  .violation-table .col-barangay{width:13%}
  .violation-table .col-date{width:12%}
  .violation-table .col-status{width:9%}
  .violation-table .col-action{width:9%}
  .role-main .violation-table .violation-reference,
  .role-main .violation-table .violation-date,
  .role-main .violation-table .violation-status,
  .role-main .violation-table .violation-action{white-space:nowrap}
  .violation-title{display:block;font-weight:700;line-height:1.4}
  .violation-meta{display:block;margin-top:4px;color:var(--muted);font-size:11px;line-height:1.45}
  .violation-pagination{padding:14px 18px}
  .violation-dialog{width:min(720px,calc(100vw - 32px));max-width:720px;max-height:calc(100dvh - 32px);padding:22px}
  .violation-dialog-head{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:18px}
  .violation-dialog-head h2{margin:0;font-size:19px}
  .violation-form{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
  .violation-form>div{min-width:0}
  .violation-form label{display:block;margin-bottom:5px;font-size:12px;font-weight:600}
  .violation-form input,.violation-form select,.violation-form textarea{width:100%;min-width:0}
  .violation-form select[multiple]{min-height:110px}
  .violation-form textarea{min-height:90px;padding:9px 11px;border:1px solid var(--line);border-radius:8px;background:var(--card);color:var(--ink);font:inherit;resize:vertical}
  .violation-form .wide,.violation-form .actions{grid-column:1/-1}
  .violation-form .actions{display:flex;justify-content:flex-end;gap:8px}
  .violation-form .remarks-field textarea{min-height:68px}
  .violation-errors{margin:0 0 14px;padding-left:20px;color:var(--red);font-size:12px}
  .role-main .violation-table{min-width:980px}
  @media(max-width:640px){
    .violation-toolbar{align-items:flex-start;padding:16px;flex-direction:column}
    .violation-form{grid-template-columns:1fr}
    .violation-form .wide,.violation-form .actions{grid-column:auto}
    .violation-dialog{padding:16px}
  }
</style>
@endpush

@section('content')
@php
    $userViolationLabels = [
        'duplicate' => 'Duplicate concern',
        'outside_jurisdiction' => 'Outside municipal jurisdiction',
        'incomplete' => 'Incomplete or unclear details',
        'sexual_harassment' => 'Sexual harassment / explicit content',
        'troll_spam' => 'Trolls / spam / gibberish submission',
        'misinformation' => 'Misinformation / false report',
    ];
    $actionLabels = [
        'warning' => 'Warning',
        '7_day_cooldown' => '7-Day Cooldown',
        'account_suspended' => 'Account Suspended',
    ];
@endphp

<form class="card violation-filter-toolbar admin-filter-bar" method="GET" action="{{ route('admin.violations.index') }}">
  <label class="admin-filter-field admin-filter-search" for="violation-search">Search
    <input id="violation-search" type="search" name="q" value="{{ $filters['q'] }}" placeholder="Reference or description">
  </label>
  <label class="admin-filter-field" for="violation-barangay">Barangay
    <select id="violation-barangay" name="barangay">
      <option value="">All barangays</option>
      @foreach($barangays as $barangay)<option value="{{ $barangay }}" @selected($filters['barangay'] === $barangay)>{{ $barangay }}</option>@endforeach
    </select>
  </label>
  <label class="admin-filter-field" for="violation-status">Status
    <select id="violation-status" name="status">
      <option value="">All statuses</option>
      @foreach($statuses as $status)<option value="{{ $status }}" @selected($filters['status'] === $status)>{{ ucfirst($status) }}</option>@endforeach
    </select>
  </label>
  <div class="admin-filter-actions">
    <button class="btn primary" type="submit">Filter</button>
    <a class="btn" href="{{ route('admin.violations.index') }}">Reset</a>
  </div>
</form>

<section class="card violation-archive-card" aria-labelledby="archived-records-title">
  <div class="violation-toolbar">
    <h2 id="archived-records-title">Archived records</h2>
    <span class="muted small violation-count">{{ $violations->total() }} {{ \Illuminate\Support\Str::plural('record', $violations->total()) }}</span>
  </div>
  <div class="table-wrap violation-table-wrap">
    <table class="table violation-table">
      <caption>Violation archive</caption>
      <colgroup>
        <col class="col-reference"><col class="col-violation"><col class="col-user"><col class="col-barangay"><col class="col-date"><col class="col-status"><col class="col-action">
      </colgroup>
      <thead>
        <tr><th>REFERENCE</th><th>VIOLATION &amp; ACTIONS</th><th>USER</th><th>BARANGAY</th><th>DATE</th><th>STATUS</th><th>ACTION</th></tr>
      </thead>
      <tbody>
      @forelse($violations as $violation)
        @php
          $reasonKeys = $violation->reasons ?: ($violation->reason ? explode(',', $violation->reason) : []);
          $violationTitle = $violation->user_id
              ? collect($reasonKeys)->map(fn ($reason) => $userViolationLabels[$reason] ?? str($reason)->replace('_', ' ')->title())->implode(', ')
              : ($categories[$violation->category]['label'] ?? ucfirst($violation->category));
          $actionLabel = $actionLabels[$violation->action_taken] ?? str($violation->action_taken)->replace('_', ' ')->title();
        @endphp
        <tr>
          <td class="violation-reference" data-label="REFERENCE"><strong>{{ $violation->reference }}</strong></td>
          <td data-label="VIOLATION &amp; ACTIONS">
            <strong class="violation-title">{{ $violationTitle }}</strong>
            <span class="violation-meta">
              @if($violation->concern)
                Concern {{ $violation->concern->reference }}
                @if($violation->action_taken)
                  • {{ $actionLabel }}@if($violation->strike_number) (Strike {{ $violation->strike_number }})@endif
                @endif
              @elseif($violation->action_taken)
                {{ $actionLabel }}@if($violation->strike_number) (Strike {{ $violation->strike_number }})@endif
              @endif
            </span>
          </td>
          <td data-label="USER">
            @if($violation->user)
              <strong class="violation-title">{{ $violation->user->name }}</strong>
              <span class="violation-meta">{{ $violation->user->username }}</span>
              @if($violation->user->id_number)<span class="violation-meta">Citizen ID: {{ $violation->user->id_number }}</span>@endif
            @else
              —
            @endif
          </td>
          <td data-label="BARANGAY">{{ $violation->barangay }}</td>
          <td class="violation-date" data-label="DATE">{{ $violation->occurred_at->format('M j, Y') }}</td>
          <td class="violation-status" data-label="STATUS"><span class="pill {{ $violation->status === 'resolved' ? 'green' : ($violation->status === 'dismissed' ? 'grey' : 'warning') }}">{{ ucfirst($violation->status) }}</span></td>
          <td class="violation-action" data-label="ACTION"><button class="btn small-btn" type="button" data-open="editViolation{{ $violation->id }}">Edit</button></td>
        </tr>
      @empty
        <tr><td colspan="7" class="muted empty">No violation records match these filters.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
  <div class="violation-pagination">{{ $violations->links() }}</div>
</section>

<dialog id="createViolation" class="dialog violation-dialog" aria-labelledby="create-violation-title">
  <div class="violation-dialog-head">
    <h2 id="create-violation-title">Record a violation</h2>
    <button class="dialog-close" type="button" aria-label="Close dialog" onclick="this.closest('dialog').close()">×</button>
  </div>
  @if(old('violation_form') === 'create' && $errors->any())
    <ul class="violation-errors" role="alert">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
  @endif
  <form class="violation-form" method="POST" action="{{ route('admin.violations.store') }}">
    @csrf
    <input type="hidden" name="violation_form" value="create">
    <div><label for="new-violation-barangay">Barangay</label>
      <select id="new-violation-barangay" name="barangay" required>
        <option value="">Select barangay</option>
        @foreach($barangays as $barangay)<option value="{{ $barangay }}" @selected(old('barangay') === $barangay)>{{ $barangay }}</option>@endforeach
      </select>
    </div>
    <div><label for="new-violation-category">Violation type</label>
      <select id="new-violation-category" name="category" required>
        <option value="">Select type</option>
        @foreach($categories as $key => $category)
          @if($category['selectable'] ?? true)<option value="{{ $key }}" @selected(old('category') === $key)>{{ $category['label'] }}</option>@endif
        @endforeach
      </select>
    </div>
    <div><label for="new-violation-date">Occurrence date</label><input id="new-violation-date" type="date" name="occurred_at" value="{{ old('occurred_at', now()->toDateString()) }}" required></div>
    <div><label for="new-violation-status">Status</label>
      <select id="new-violation-status" name="status" required>
        @foreach($statuses as $status)<option value="{{ $status }}" @selected(old('status', 'open') === $status)>{{ ucfirst($status) }}</option>@endforeach
      </select>
    </div>
    <div class="wide"><label for="new-violation-description">Description</label><textarea id="new-violation-description" name="description" maxlength="5000" required>{{ old('description') }}</textarea></div>
    <div class="actions">
      <button class="btn" type="button" onclick="this.closest('dialog').close()">Cancel</button>
      <button class="btn primary" type="submit">Save violation</button>
    </div>
  </form>
</dialog>

@foreach($violations as $violation)
<dialog id="editViolation{{ $violation->id }}" class="dialog violation-dialog" aria-labelledby="edit-violation-title-{{ $violation->id }}">
  <x-back-link close-dialog label="Back to violations" class="dialog-back-link" />
  <div class="violation-dialog-head">
    <h2 id="edit-violation-title-{{ $violation->id }}">Edit record <span class="muted small">{{ $violation->reference }}</span></h2>
    <button class="dialog-close" type="button" aria-label="Close dialog" onclick="this.closest('dialog').close()">×</button>
  </div>
  @if(old('violation_form') === 'edit-'.$violation->id && $errors->any())
    <ul class="violation-errors" role="alert">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
  @endif
  <form class="violation-form" method="POST" action="{{ route('admin.violations.update', $violation) }}" data-violation-status-form>
    @csrf
    @method('PUT')
    <input type="hidden" name="violation_form" value="edit-{{ $violation->id }}">
    <div><label for="barangay-{{ $violation->id }}">Barangay</label>
      <select id="barangay-{{ $violation->id }}" name="barangay" required>
        @foreach($barangays as $barangay)<option value="{{ $barangay }}" @selected(old('barangay', $violation->barangay) === $barangay)>{{ $barangay }}</option>@endforeach
      </select>
    </div>
    @if($violation->user_id && $violation->category === 'user_violation')
      @php
        $selectedReasons = old('reasons', $violation->reasons ?: ($violation->reason ? explode(',', $violation->reason) : []));
        if (! is_array($selectedReasons)) {
            $selectedReasons = [$selectedReasons];
        }
      @endphp
      <div class="wide"><label for="reasons-{{ $violation->id }}">Violation categories</label>
        <select id="reasons-{{ $violation->id }}" name="reasons[]" multiple required aria-describedby="reasons-help-{{ $violation->id }}">
          @foreach($userViolationReasons as $reason)
            <option value="{{ $reason }}" @selected(in_array($reason, $selectedReasons, true))>{{ $userViolationLabels[$reason] }}</option>
          @endforeach
        </select>
        <small id="reasons-help-{{ $violation->id }}" class="muted small">Select all categories recorded for this concern.</small>
      </div>
    @else
      <div><label for="category-{{ $violation->id }}">Violation type</label>
        <select id="category-{{ $violation->id }}" name="category" required>
          @if($violation->category === 'user_violation')<option value="user_violation" @selected(old('category', $violation->category) === 'user_violation')>User violation</option>@endif
          @foreach($categories as $key => $category)
            @if($category['selectable'] ?? true)<option value="{{ $key }}" @selected(old('category', $violation->category) === $key)>{{ $category['label'] }}</option>@endif
          @endforeach
        </select>
      </div>
    @endif
    <div><label for="date-{{ $violation->id }}">Occurrence date</label><input id="date-{{ $violation->id }}" type="date" name="occurred_at" value="{{ old('occurred_at', $violation->occurred_at->toDateString()) }}" required></div>
    <div><label for="status-{{ $violation->id }}">Status</label>
      <select id="status-{{ $violation->id }}" name="status" data-violation-status data-original-status="{{ $violation->status }}" required>
        @foreach($statuses as $status)<option value="{{ $status }}" @selected(old('status', $violation->status) === $status)>{{ ucfirst($status) }}</option>@endforeach
      </select>
    </div>
    @if($violation->remarks)
      <div class="wide remarks-field"><label for="remarks-{{ $violation->id }}">Original remarks</label><textarea id="remarks-{{ $violation->id }}" readonly>{{ $violation->remarks }}</textarea></div>
    @endif
    <div class="wide"><label for="description-{{ $violation->id }}">Description</label><textarea id="description-{{ $violation->id }}" name="description" maxlength="5000" required>{{ old('description', $violation->description) }}</textarea></div>
    <div class="actions">
      <button class="btn primary" type="submit">Save changes</button>
    </div>
  </form>
</dialog>
@endforeach
@endsection

@push('scripts')
<script>
  document.addEventListener('DOMContentLoaded', function () {
    const form = @json(old('violation_form'));
    if (form === 'create') {
      document.getElementById('createViolation')?.showModal();
    } else if (typeof form === 'string' && form.indexOf('edit-') === 0) {
      document.getElementById('editViolation' + form.slice(5))?.showModal();
    }

    document.querySelectorAll('[data-violation-status-form]').forEach(function (formElement) {
      formElement.addEventListener('submit', function (event) {
        const status = formElement.querySelector('[data-violation-status]');
        if (!status || status.value === status.dataset.originalStatus) return;

        const message = status.value === 'dismissed'
          ? 'Dismiss this violation? This removes one active strike and immediately recalculates the citizen’s account state. Their account may be restored or downgraded from suspension to a cooldown.'
          : (status.value === 'resolved'
            ? 'Resolve this case? The confirmed violation remains an active strike.'
            : 'Reopen this violation? It will count as an active strike again and the citizen’s account tier will be recalculated.');
        if (!window.confirm(message)) event.preventDefault();
      });
    });
  });
</script>
@endpush
