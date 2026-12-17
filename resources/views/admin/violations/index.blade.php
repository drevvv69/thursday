@extends(request()->routeIs('staff.violations.*') ? 'layouts.staff' : 'layouts.admin')
@section('title', 'Violations Archive')
@section('heading', 'Violations Archive')
@section('lead', 'Record and manage violation cases for municipal follow-up.')

@section('heading-actions')
  <button class="btn primary violation-create-button" type="button" data-open="createViolation">+ Log Manual Violation</button>
@endsection

@push('head')
@if(request()->routeIs('staff.violations.*'))
  <link rel="stylesheet" href="{{ asset('css/admin.css') }}">
@endif
<style>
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
  .violation-table .col-actions{width:9%}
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
  .violation-category-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:6px 10px}
  .violation-category-grid .violation-category-option{display:flex!important;align-items:flex-start;gap:8px;margin:0;font-weight:400;line-height:1.35}
  .violation-category-grid input[type="checkbox"]{width:auto!important;min-width:auto;margin-top:2px;accent-color:var(--primary)}
  .violation-form textarea{min-height:90px;padding:9px 11px;border:1px solid var(--line);border-radius:8px;background:var(--card);color:var(--ink);font:inherit;resize:vertical}
  .violation-form .wide,.violation-form .actions{grid-column:1/-1}
  .violation-form .actions{display:flex;justify-content:flex-end;gap:8px}
  .violation-form .remarks-field textarea{min-height:68px}
  .violation-errors{margin:0 0 14px;padding-left:20px;color:var(--red);font-size:12px}
  .role-main .violation-table{min-width:980px}
  @media(max-width:640px){
    .violation-form{grid-template-columns:1fr}
    .violation-form .wide,.violation-form .actions{grid-column:auto}
    .violation-category-grid{grid-template-columns:1fr}
    .violation-dialog{padding:16px}
  }
</style>
@endpush

@section('content')
@if($errors->any())
  <div class="flash err" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif
@php
    $violationsRoutePrefix = request()->routeIs('staff.violations.*') ? 'staff.violations' : 'admin.violations';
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

<x-admin.table-card
  class="violation-archive-card"
  title="Archived records"
  subtitle="Manual citations and violation records for municipal follow-up."
>
  <x-slot:actions>
    <x-data-toolbar
      :count="$violations->total().' records'"
      :csv-url="route($violationsRoutePrefix.'.export.csv', request()->query())"
      :pdf-url="route($violationsRoutePrefix.'.export.pdf', request()->query())"
    />
  </x-slot:actions>
  <x-slot:filters>
    <form class="admin-filter-bar violation-filter-toolbar" method="GET" action="{{ route($violationsRoutePrefix.'.index') }}" data-date-range-filter>
      <label class="admin-filter-field admin-filter-search" for="violation-search">Search
        <input id="violation-search" type="search" name="q" value="{{ $filters['q'] }}" placeholder="Reference or description">
      </label>
      <label class="admin-filter-field" for="violation-barangay">Barangay
        <select class="form-select" id="violation-barangay" name="barangay">
          <option value="">All barangays</option>
          @foreach($barangays as $barangay)<option value="{{ $barangay }}" @selected($filters['barangay'] === $barangay)>{{ $barangay }}</option>@endforeach
        </select>
      </label>
      <label class="admin-filter-field" for="violation-status">Status
        <select class="form-select" id="violation-status" name="status">
          <option value="">All statuses</option>
          @foreach($statuses as $status)<option value="{{ $status }}" @selected($filters['status'] === $status)>{{ ucfirst($status) }}</option>@endforeach
        </select>
      </label>
      <label class="admin-filter-field" for="violation-range">Time range
        <select class="form-select" id="violation-range" name="range">
          <option value="all" @selected($filters['range'] === 'all')>All time</option>
          <option value="today" @selected($filters['range'] === 'today')>Today</option>
          <option value="7d" @selected($filters['range'] === '7d')>Last 7 days</option>
          <option value="30d" @selected($filters['range'] === '30d')>Last 30 days</option>
          <option value="custom" @selected($filters['range'] === 'custom')>Custom range</option>
        </select>
      </label>
      <label class="admin-filter-field admin-date-field" for="violation-start">Start date
        <input id="violation-start" type="date" name="start_date" value="{{ $filters['start_date'] }}">
      </label>
      <label class="admin-filter-field admin-date-field" for="violation-end">End date
        <input id="violation-end" type="date" name="end_date" value="{{ $filters['end_date'] }}">
      </label>
      <div class="admin-filter-actions">
        <button class="btn primary" type="submit">Filter</button>
        <a class="btn admin-filter-reset" href="{{ route($violationsRoutePrefix.'.index') }}">Reset</a>
      </div>
    </form>
  </x-slot:filters>
  <div class="table-wrap violation-table-wrap">
    <table class="table violation-table">
      <caption>Violation archive</caption>
      <colgroup>
        <col class="col-reference"><col class="col-violation"><col class="col-user"><col class="col-barangay"><col class="col-date"><col class="col-status"><col class="col-actions">
      </colgroup>
      <thead>
        <tr><th class="ps-4">REFERENCE</th><th>VIOLATION &amp; ACTIONS</th><th>USER</th><th>BARANGAY</th><th>DATE</th><th>STATUS</th><th>ACTIONS</th></tr>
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
          <td class="violation-reference ps-4" data-label="REFERENCE"><strong>{{ $violation->reference }}</strong></td>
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
            @if($violation->citedUser || $violation->user)
              @php
                $displayedUser = $violation->citedUser ?: $violation->user;
              @endphp
              <strong class="violation-title">{{ $displayedUser->name }}</strong>
              <span class="violation-meta">{{ $displayedUser->username }}</span>
              @if($displayedUser->id_number)<span class="violation-meta">Citizen ID: {{ $displayedUser->id_number }}</span>@endif
            @else
              —
            @endif
          </td>
          <td data-label="BARANGAY">{{ $violation->barangay }}</td>
          <td class="violation-date" data-label="DATE">{{ $violation->occurred_at->format('d M Y') }}</td>
          <td class="violation-status" data-label="STATUS"><span class="pill {{ $violation->status === 'resolved' ? 'green' : ($violation->status === 'dismissed' ? 'grey' : 'warning') }}">{{ ucfirst($violation->status) }}</span></td>
          <td class="violation-action" data-label="ACTIONS"><button class="btn small-btn" type="button" data-open="editViolation{{ $violation->id }}">Edit</button></td>
        </tr>
      @empty
        <tr><td colspan="7" class="muted empty">No violation records match these filters.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
  <x-slot:footer>
    <span>
      @if($violations->hasPages())
        Showing {{ $violations->firstItem() }}–{{ $violations->lastItem() }} of {{ $violations->total() }} records
      @else
        Showing all {{ $violations->total() }} {{ \Illuminate\Support\Str::plural('record', $violations->total()) }}
      @endif
    </span>
    @if($violations->hasPages())
      <span class="pager">
        @if($violations->onFirstPage())<span>Previous</span>@else<a href="{{ $violations->previousPageUrl() }}">Previous</a>@endif
        @if($violations->hasMorePages())<a href="{{ $violations->nextPageUrl() }}">Next</a>@else<span>Next</span>@endif
      </span>
    @endif
  </x-slot:footer>
</x-admin.table-card>

<dialog id="createViolation" class="dialog violation-dialog" aria-labelledby="create-violation-title">
  <div class="violation-dialog-head">
    <h2 id="create-violation-title">Log a manual violation</h2>
    <button class="dialog-close" type="button" aria-label="Close dialog" onclick="this.closest('dialog').close()">×</button>
  </div>
  <p class="muted small">Use this form for a walk-in report or an LGU-initiated citation. Link an ordinance and cited citizen when known; account-conduct strikes are reported separately.</p>
  @if(old('violation_form') === 'create' && $errors->any())
    <ul class="violation-errors" role="alert">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
  @endif
  <form class="violation-form" method="POST" action="{{ route($violationsRoutePrefix.'.store') }}">
    @csrf
    <input type="hidden" name="violation_form" value="create">
    <div><label for="new-violation-barangay">Barangay</label>
      <select class="form-select" id="new-violation-barangay" name="barangay" required>
        <option value="">Select barangay</option>
        @foreach($barangays as $barangay)<option value="{{ $barangay }}" @selected(old('barangay') === $barangay)>{{ $barangay }}</option>@endforeach
      </select>
    </div>
    <div><label for="new-violation-category">Violation type</label>
      <select class="form-select" id="new-violation-category" name="category" required>
        <option value="">Select type</option>
        @foreach($categories as $key => $category)
          @if(($category['selectable'] ?? true) || $key === 'other')<option value="{{ $key }}" @selected(old('category') === $key)>{{ $category['label'] }}</option>@endif
        @endforeach
      </select>
    </div>
    <div><label for="new-violation-ordinance">Ordinance (optional)</label>
      <select class="form-select" id="new-violation-ordinance" name="ordinance_id">
        <option value="">Not linked to an ordinance</option>
        @foreach($ordinances as $ordinance)
          <option value="{{ $ordinance->id }}" @selected((string) old('ordinance_id') === (string) $ordinance->id)>{{ $ordinance->number }} · {{ \Illuminate\Support\Str::limit($ordinance->title, 75) }}</option>
        @endforeach
      </select>
    </div>
    <div><label for="new-violation-cited-user">Cited citizen (optional)</label>
      <select class="form-select" id="new-violation-cited-user" name="cited_user_id">
        <option value="">No citizen linked</option>
        @foreach($citedUsers as $citedUser)
          <option value="{{ $citedUser->id }}" @selected((string) old('cited_user_id') === (string) $citedUser->id)>{{ $citedUser->name }} · {{ $citedUser->username }}</option>
        @endforeach
      </select>
    </div>
    <div><label for="new-violation-date">Occurrence date</label><input id="new-violation-date" type="date" name="occurred_at" value="{{ old('occurred_at', now()->toDateString()) }}" required></div>
    <div><label for="new-violation-status">Status</label>
      <select class="form-select" id="new-violation-status" name="status" required>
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
  <form class="violation-form" method="POST" action="{{ route($violationsRoutePrefix.'.update', $violation) }}" data-violation-status-form>
    @csrf
    @method('PUT')
    <input type="hidden" name="violation_form" value="edit-{{ $violation->id }}">
    <div><label for="barangay-{{ $violation->id }}">Barangay</label>
      <select class="form-select" id="barangay-{{ $violation->id }}" name="barangay" required>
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
        <div class="violation-category-grid" id="reasons-{{ $violation->id }}" role="group" aria-describedby="reasons-help-{{ $violation->id }}">
          @foreach($userViolationReasons as $reason)
            <label class="violation-category-option" for="reason-{{ $violation->id }}-{{ $reason }}">
              <input type="checkbox" id="reason-{{ $violation->id }}-{{ $reason }}" name="reasons[]" value="{{ $reason }}" @checked(in_array($reason, $selectedReasons, true))>
              <span>{{ $userViolationLabels[$reason] }}</span>
            </label>
          @endforeach
        </div>
        <small id="reasons-help-{{ $violation->id }}" class="muted small">Select all categories recorded for this concern.</small>
      </div>
    @else
      <div><label for="category-{{ $violation->id }}">Violation type</label>
        <select class="form-select" id="category-{{ $violation->id }}" name="category" required>
          @if($violation->category === 'user_violation')<option value="user_violation" @selected(old('category', $violation->category) === 'user_violation')>User violation</option>@endif
          @foreach($categories as $key => $category)
            @if(($category['selectable'] ?? true) || $key === 'other')<option value="{{ $key }}" @selected(old('category', $violation->category) === $key)>{{ $category['label'] }}</option>@endif
          @endforeach
        </select>
      </div>
      <div><label for="ordinance-{{ $violation->id }}">Ordinance (optional)</label>
        <select class="form-select" id="ordinance-{{ $violation->id }}" name="ordinance_id">
          <option value="">Not linked to an ordinance</option>
          @foreach($ordinances as $ordinance)
            <option value="{{ $ordinance->id }}" @selected((string) old('ordinance_id', $violation->ordinance_id) === (string) $ordinance->id)>{{ $ordinance->number }} · {{ \Illuminate\Support\Str::limit($ordinance->title, 75) }}</option>
          @endforeach
        </select>
      </div>
      <div><label for="cited-user-{{ $violation->id }}">Cited citizen (optional)</label>
        <select class="form-select" id="cited-user-{{ $violation->id }}" name="cited_user_id">
          <option value="">No citizen linked</option>
          @foreach($citedUsers as $citedUser)
            <option value="{{ $citedUser->id }}" @selected((string) old('cited_user_id', $violation->cited_user_id) === (string) $citedUser->id)>{{ $citedUser->name }} · {{ $citedUser->username }}</option>
          @endforeach
        </select>
      </div>
    @endif
    <div><label for="date-{{ $violation->id }}">Occurrence date</label><input id="date-{{ $violation->id }}" type="date" name="occurred_at" value="{{ old('occurred_at', $violation->occurred_at->toDateString()) }}" required></div>
    <div><label for="status-{{ $violation->id }}">Status</label>
      <select class="form-select" id="status-{{ $violation->id }}" name="status" data-violation-status data-original-status="{{ $violation->status }}" required>
        @foreach($statuses as $status)<option value="{{ $status }}" @selected(old('status', $violation->status) === $status)>{{ ucfirst($status) }}</option>@endforeach
      </select>
    </div>
    @php
      $canEditRemarks = auth()->user()?->isAdmin() ?? false;
    @endphp
    <div class="wide remarks-field">
      <label for="remarks-{{ $violation->id }}">Original remarks</label>
      <textarea id="remarks-{{ $violation->id }}" @if($canEditRemarks) name="remarks" @else readonly @endif maxlength="5000">{{ old('remarks', $violation->remarks) }}</textarea>
      <small class="muted small">Locked for audit trail; Admin override only.</small>
    </div>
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
        const categoryGrid = formElement.querySelector('.violation-category-grid');
        if (categoryGrid && !categoryGrid.querySelector('input[type="checkbox"]:checked')) {
          window.alert('Select at least one violation category.');
          event.preventDefault();
          return;
        }

        const status = formElement.querySelector('[data-violation-status]');
        if (!status || status.value === status.dataset.originalStatus) return;

        const message = status.value === 'dismissed'
          ? 'Dismiss this violation? This removes one active strike and immediately recalculates the citizen’s account state. Their account may return to active status when fewer than three active strikes remain.'
          : (status.value === 'resolved'
            ? 'Resolve this case? The confirmed violation remains an active strike.'
            : 'Reopen this violation? It will count as an active strike again and the citizen’s account tier will be recalculated.');
        if (!window.confirm(message)) event.preventDefault();
      });
    });
  });
</script>
@endpush
