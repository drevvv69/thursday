@extends('layouts.admin')
@section('title', 'Concern Triage')
@section('heading', 'Concern Triage')
@section('lead', 'Review complete citizen tickets in FIFO order, track service deadlines, and link related reports.')

@push('head')
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
<link rel="stylesheet" href="{{ asset('css/admin-triage.css') }}">
@endpush

@section('content')
@if($errors->any())
  <div class="alert alert-danger" role="alert">
    <strong>Action not completed.</strong>
    <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
  </div>
@endif

<section class="triage-kpis row g-3 mb-4" aria-label="Concern queue and service level summary">
  <div class="col-12 col-sm-6 col-xl-3"><article class="card h-100 triage-kpi">
    <span class="text-secondary">Pending Review (FIFO)</span><strong>{{ number_format($kpis['pending']) }}</strong>
    <small>Oldest complete submission first</small>
  </article></div>
  <div class="col-12 col-sm-6 col-xl-3"><article class="card h-100 triage-kpi triage-kpi--warning">
    <span class="text-secondary">Nearing 72-Hour EO No. 6 Limit</span><strong>{{ number_format($kpis['nearing']) }}</strong>
    <small>Due within the next {{ $slaHoursThreshold }} hours</small>
  </article></div>
  <div class="col-12 col-sm-6 col-xl-3"><article class="card h-100 triage-kpi">
    <span class="text-secondary">Active / In Progress</span><strong>{{ number_format($kpis['active']) }}</strong>
    <small>RA 11032 resolution target assigned</small>
  </article></div>
  <div class="col-12 col-sm-6 col-xl-3"><article class="card h-100 triage-kpi triage-kpi--duplicate">
    <span class="text-secondary">Flagged Duplicate Clusters</span><strong>{{ number_format($kpis['duplicate_clusters']) }}</strong>
    <small>Master tickets with linked reports</small>
  </article></div>
</section>

<form class="card card-body triage-filter-bar mb-3" method="GET" action="{{ route('admin.concerns.index') }}">
  <label class="triage-filter-field">Status
    <select class="form-select" name="status">
      <option value="">All statuses</option>
      @foreach(['pending_review' => 'Pending Review', 'in_progress' => 'Validated / In Progress', 'duplicate' => 'Duplicate', 'rejected' => 'Rejected / Nuisance', 'resolved' => 'Resolved'] as $value => $label)
        <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
      @endforeach
    </select>
  </label>
  <label class="triage-filter-field">Incident barangay
    <select class="form-select" name="barangay_id">
      <option value="">All barangays</option>
      @foreach($barangays as $barangay)
        <option value="{{ $barangay->id }}" @selected((string) $filters['barangay_id'] === (string) $barangay->id)>{{ $barangay->name }}</option>
      @endforeach
    </select>
  </label>
  <label class="triage-filter-field triage-filter-field--wide">Matched ordinance
    <select class="form-select" name="ordinance_id">
      <option value="">All ordinances</option>
      @foreach($ordinances as $ordinance)
        <option value="{{ $ordinance->id }}" @selected((string) $filters['ordinance_id'] === (string) $ordinance->id)>{{ $ordinance->number }} · {{ $ordinance->title }}</option>
      @endforeach
    </select>
  </label>
  <label class="triage-filter-field">SLA urgency
    <select class="form-select" name="urgency">
      <option value="">All urgency levels</option>
      <option value="nearing" @selected($filters['urgency'] === 'nearing')>Nearing 72-hour deadline</option>
      <option value="overdue" @selected($filters['urgency'] === 'overdue')>Overdue</option>
      <option value="on_track" @selected($filters['urgency'] === 'on_track')>On track</option>
    </select>
  </label>
  <div class="triage-filter-actions">
    <button class="btn btn-dark" type="submit">Apply filters</button>
    <a class="btn btn-outline-secondary" href="{{ route('admin.concerns.index') }}">Reset</a>
  </div>
</form>

<section class="card triage-queue-card">
  <div class="card-header d-flex justify-content-between align-items-center gap-3 flex-wrap">
    <div><h2 class="h5 mb-1">Triage queue</h2><p class="text-secondary mb-0">First-In, First-Out · {{ $concerns->total() }} tickets</p></div>
    <div class="d-flex align-items-center gap-2 flex-wrap">
      <form method="GET" action="{{ route('admin.concerns.index') }}" class="triage-group-form">
        @foreach(['status', 'barangay_id', 'ordinance_id', 'urgency'] as $filterKey)
          @if($filters[$filterKey] !== '')<input type="hidden" name="{{ $filterKey }}" value="{{ $filters[$filterKey] }}">@endif
        @endforeach
        <label class="form-check triage-group-toggle">
          <input class="form-check-input" type="checkbox" name="group" value="1" @checked($filters['group']) onchange="this.form.submit()">
          <span class="form-check-label">Group by Barangay + Ordinance</span>
        </label>
      </form>
      <span class="badge text-bg-light">Page {{ $concerns->currentPage() }} of {{ max(1, $concerns->lastPage()) }}</span>
    </div>
  </div>

  <div class="triage-bulk-toolbar" id="triageBulkToolbar" hidden>
    <strong><span id="triageSelectedCount">0</span> selected</strong>
    <form method="POST" action="{{ route('admin.concerns.bulk-merge') }}" id="bulkMergeForm" class="triage-bulk-form">
      @csrf
      <div id="bulkMergeTicketIds"></div>
      <label for="batchMasterTicket" class="visually-hidden">Choose master ticket</label>
      <select class="form-select form-select-sm" id="batchMasterTicket" name="master_ticket_id" required disabled>
        <option value="">Choose selected master</option>
      </select>
      <button type="submit" class="btn btn-sm btn-primary" id="batchMergeButton" disabled>Batch Merge into Master Ticket</button>
    </form>
    <form method="POST" action="{{ route('admin.concerns.bulk-reject') }}" id="bulkRejectForm" class="triage-bulk-reject-form">
      @csrf
      <div id="bulkRejectTicketIds"></div>
      <label for="batchRejectReason" class="visually-hidden">Reason for batch rejection</label>
      <input class="form-control form-control-sm" id="batchRejectReason" name="remarks" minlength="20" maxlength="2000" placeholder="Reason (20+ characters)" required>
      <button type="submit" class="btn btn-sm btn-danger" id="batchRejectButton" disabled>Batch Reject as Nuisance</button>
    </form>
  </div>

  <div class="table-responsive">
    <table class="table table-hover align-middle triage-table mb-0">
      <caption class="visually-hidden">Admin concern triage queue, ordered oldest submission first</caption>
      <thead><tr>
        <th scope="col"><input type="checkbox" class="form-check-input" id="selectAllTriage" aria-label="Select eligible tickets on this page"></th>
        <th scope="col">Ticket # &amp; Timestamp</th>
        <th scope="col">Photo</th>
        <th scope="col">Concern Title &amp; Barangay</th>
        <th scope="col">Auto-Matched Ordinance</th>
        <th scope="col">Citizen &amp; Strikes</th>
        <th scope="col">72-Hr SLA</th>
        <th scope="col">Status &amp; Quick Actions</th>
      </tr></thead>
      <tbody>
      @if($concerns->isEmpty())
        <tr><td colspan="8" class="text-center text-secondary py-5">No tickets match these filters.</td></tr>
      @elseif($groupedConcerns)
        @foreach($groupedConcerns as $group)
          @php
            $first = $group->first();
            $best = $first->matchedOrdinance ?: $first->matches->sortByDesc('score')->first()?->ordinance;
          @endphp
          <tr class="triage-group-heading"><th colspan="8">{{ $first->incidentBarangay?->name ?: $first->barangay }} · {{ $best?->displayLabel() ?: 'No ordinance match' }} <span class="badge text-bg-secondary">{{ $group->count() }} tickets</span></th></tr>
          @foreach($group as $concern)
            @include('admin.concerns.partials.triage-row', ['concern' => $concern])
          @endforeach
        @endforeach
      @else
        @foreach($concerns as $concern)
          @include('admin.concerns.partials.triage-row', ['concern' => $concern])
        @endforeach
      @endif
      </tbody>
    </table>
  </div>
  <div class="card-footer">{{ $concerns->links() }}</div>
</section>

@foreach($concerns as $concern)
  @include('admin.concerns.partials.triage-modal', ['concern' => $concern])
@endforeach
@endsection

@push('scripts')
<script>
(() => {
  const checkboxes = Array.from(document.querySelectorAll("[data-triage-select]"));
  const toolbar = document.getElementById("triageBulkToolbar");
  const selectAll = document.getElementById("selectAllTriage");
  const masterSelect = document.getElementById("batchMasterTicket");
  const selectedCount = document.getElementById("triageSelectedCount");
  const mergeButton = document.getElementById("batchMergeButton");
  const rejectButton = document.getElementById("batchRejectButton");

  function selectedTickets() {
    return checkboxes.filter((input) => input.checked);
  }

  function addTicketInputs(containerId, tickets) {
    const container = document.getElementById(containerId);
    container.replaceChildren();
    tickets.forEach((ticket) => {
      const input = document.createElement("input");
      input.type = "hidden";
      input.name = "ticket_ids[]";
      input.value = ticket.value;
      container.appendChild(input);
    });
  }

  function updateBulkToolbar() {
    const selected = selectedTickets();
    toolbar.hidden = selected.length === 0;
    selectedCount.textContent = String(selected.length);
    addTicketInputs("bulkMergeTicketIds", selected);
    addTicketInputs("bulkRejectTicketIds", selected);
    masterSelect.replaceChildren(new Option("Choose selected master", ""));
    selected.forEach((ticket) => {
      masterSelect.add(new Option(ticket.dataset.reference, ticket.value));
    });
    masterSelect.disabled = selected.length < 2;
    mergeButton.disabled = selected.length < 2 || !masterSelect.value;
    rejectButton.disabled = selected.length < 1;
    if (selectAll) {
      const eligible = checkboxes.filter((input) => !input.disabled);
      selectAll.checked = eligible.length > 0 && eligible.every((input) => input.checked);
      selectAll.indeterminate = eligible.some((input) => input.checked) && !selectAll.checked;
    }
  }

  checkboxes.forEach((input) => input.addEventListener("change", updateBulkToolbar));
  if (selectAll) {
    selectAll.addEventListener("change", () => {
      checkboxes.filter((input) => !input.disabled).forEach((input) => input.checked = selectAll.checked);
      updateBulkToolbar();
    });
  }
  masterSelect.addEventListener("change", updateBulkToolbar);
  document.getElementById("batchMergeForm").addEventListener("submit", (event) => {
    if (!masterSelect.value || selectedTickets().length < 2) event.preventDefault();
  });
  document.getElementById("bulkRejectForm").addEventListener("submit", (event) => {
    const reason = document.getElementById("batchRejectReason");
    if (selectedTickets().length < 1 || reason.value.trim().length < 20) {
      event.preventDefault();
      reason.setCustomValidity(reason.value.trim().length < 20 ? "Write at least 20 characters explaining this batch rejection." : "");
      reason.reportValidity();
    } else {
      reason.setCustomValidity("");
    }
  });
  document.querySelectorAll(".triage-master-select").forEach((select) => {
    const currentBarangay = select.dataset.incidentBarangay;
    const categories = JSON.parse(select.dataset.categories || "[]");
    const ordinance = select.dataset.ordinance || "";
    Array.from(select.options).forEach((option) => {
      if (!option.value) return;
      const sameBarangay = option.dataset.incidentBarangay === currentBarangay;
      const otherCategories = JSON.parse(option.dataset.categories || "[]");
      const sameCategory = categories.some((category) => otherCategories.includes(category));
      const sameOrdinance = ordinance !== "" && option.dataset.ordinance === ordinance;
      option.hidden = !(sameBarangay && (sameCategory || sameOrdinance));
    });
  });

  function updateDeadlines() {
    document.querySelectorAll(".eo6-countdown[data-deadline]").forEach((node) => {
      const seconds = Math.floor((new Date(node.dataset.deadline).getTime() - Date.now()) / 1000);
      const absolute = Math.abs(seconds);
      const hours = Math.floor(absolute / 3600);
      const minutes = Math.floor((absolute % 3600) / 60);
      node.textContent = seconds < 0
        ? "Overdue by " + hours + "h " + minutes + "m"
        : hours + "h " + minutes + "m remaining";
      node.classList.toggle("text-danger", seconds < 0);
      node.classList.toggle("text-warning-emphasis", seconds >= 0 && seconds <= 86400);
    });
  }
  updateBulkToolbar();
  updateDeadlines();
  window.setInterval(updateDeadlines, 30000);
})();
</script>
@endpush
