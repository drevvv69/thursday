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

<section class="kpi-grid triage-kpi-grid" aria-label="Concern queue and service level summary">
  <article class="kpi-card kpi-card--primary triage-kpi">
    <span class="kpi-label">Pending Review (FIFO)</span>
    <strong class="kpi-value">{{ number_format($kpis['pending']) }}</strong>
    <span class="kpi-detail">Oldest complete submission first</span>
  </article>
  <article class="kpi-card triage-kpi {{ $kpis['nearing'] > 0 ? 'triage-kpi--warning' : '' }}">
    <span class="kpi-label">Nearing 72-Hour EO No. 6 Limit</span>
    <strong class="kpi-value">{{ number_format($kpis['nearing']) }}</strong>
    <span class="kpi-detail">Due within the next {{ $slaHoursThreshold }} hours</span>
  </article>
  <article class="kpi-card triage-kpi">
    <span class="kpi-label">Active / In Progress</span>
    <strong class="kpi-value">{{ number_format($kpis['active']) }}</strong>
    <span class="kpi-detail">RA 11032 resolution target assigned</span>
  </article>
  <article class="kpi-card triage-kpi">
    <span class="kpi-label">Flagged Duplicate Clusters</span>
    <strong class="kpi-value">{{ number_format($kpis['duplicate_clusters']) }}</strong>
    <span class="kpi-detail">Master tickets with linked reports</span>
  </article>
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

  <div class="table-responsive">
    <table class="table table-hover align-middle triage-table mb-0">
      <caption class="visually-hidden">Admin concern triage queue, ordered oldest submission first</caption>
      <colgroup>
        <col style="width:20%">
        <col style="width:30%">
        <col style="width:22%">
        <col style="width:17%">
        <col style="width:11%">
      </colgroup>
      <thead><tr>
        <th scope="col">Ticket</th>
        <th scope="col">Concern &amp; Citizen</th>
        <th scope="col">Auto-Matched Ordinance</th>
        <th scope="col">SLA &amp; Status</th>
        <th scope="col" class="triage-action-heading">Action</th>
      </tr></thead>
      <tbody>
      @if($concerns->isEmpty())
        <tr><td colspan="5" class="text-center text-secondary py-5">No tickets match these filters.</td></tr>
      @elseif($groupedConcerns)
        @foreach($groupedConcerns as $group)
          @php
            $first = $group->first();
            $best = $first->matchedOrdinance ?: $first->matches->sortByDesc('score')->first()?->ordinance;
          @endphp
          <tr class="triage-group-heading"><th colspan="5">{{ $first->incidentBarangay?->name ?: $first->barangay }} · {{ $best?->displayLabel() ?: 'No ordinance match' }} <span class="badge text-bg-secondary">{{ $group->count() }} tickets</span></th></tr>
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

<dialog id="triagePhotoLightbox" class="triage-photo-lightbox" aria-label="Full-size evidence photo">
  <button type="button" class="triage-photo-lightbox-close" data-triage-photo-close aria-label="Close full-size photo">×</button>
  <img id="triagePhotoLightboxImage" src="" alt="Full-size concern evidence">
</dialog>

@foreach($concerns as $concern)
  @include('admin.concerns.partials.triage-modal', ['concern' => $concern])
@endforeach
@endsection

@push('scripts')
<script>
(() => {
  const photoLightbox = document.getElementById("triagePhotoLightbox");
  const photoLightboxImage = document.getElementById("triagePhotoLightboxImage");
  document.querySelectorAll("[data-triage-photo-url]").forEach((button) => {
    button.addEventListener("click", () => {
      photoLightboxImage.src = button.dataset.triagePhotoUrl;
      photoLightbox.showModal();
    });
  });
  document.querySelector("[data-triage-photo-close]")?.addEventListener("click", () => photoLightbox.close());
  photoLightbox?.addEventListener("click", (event) => {
    if (event.target === photoLightbox) photoLightbox.close();
  });

  document.querySelectorAll(".triage-inspect-modal").forEach((modal) => {
    modal.querySelectorAll("[data-triage-decision-tab]").forEach((tab) => {
      tab.addEventListener("click", () => {
        modal.querySelectorAll("[data-triage-decision-tab]").forEach((item) => {
          item.setAttribute("aria-selected", item === tab ? "true" : "false");
        });
        modal.querySelectorAll("[data-triage-decision-panel]").forEach((panel) => {
          panel.hidden = panel.dataset.triageDecisionPanel !== tab.dataset.triageDecisionTab;
        });
      });
    });
  });

  const inspectModals = Array.from(document.querySelectorAll(".triage-inspect-modal"));
  function updateModalNavigation(modal) {
    const index = inspectModals.indexOf(modal);
    modal.querySelector('[data-triage-modal-nav="previous"]').disabled = index <= 0;
    modal.querySelector('[data-triage-modal-nav="next"]').disabled = index < 0 || index >= inspectModals.length - 1;
  }
  inspectModals.forEach((modal) => {
    updateModalNavigation(modal);
    modal.addEventListener("shown.bs.modal", () => updateModalNavigation(modal));
  });
  document.querySelectorAll("[data-triage-modal-nav]").forEach((button) => {
    button.addEventListener("click", () => {
      const current = button.closest(".triage-inspect-modal");
      const index = inspectModals.indexOf(current);
      const delta = button.dataset.triageModalNav === "previous" ? -1 : 1;
      const target = inspectModals[index + delta];
      if (!target || !window.bootstrap) return;
      const currentInstance = window.bootstrap.Modal.getInstance(current);
      const targetInstance = window.bootstrap.Modal.getOrCreateInstance(target);
      if (currentInstance) {
        current.addEventListener("hidden.bs.modal", () => targetInstance.show(), { once: true });
        currentInstance.hide();
      } else {
        targetInstance.show();
      }
    });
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
      const days = Math.floor(absolute / 86400);
      const hours = Math.floor(absolute / 3600);
      const remainingHours = Math.floor((absolute % 86400) / 3600);
      const minutes = Math.floor((absolute % 3600) / 60);
      node.textContent = seconds < 0
        ? "Overdue by " + (days > 0 ? days + (days === 1 ? " day " : " days ") : "") + remainingHours + (remainingHours === 1 ? " hr" : " hrs")
        : hours + "h " + minutes + "m remaining";
      node.classList.toggle("text-danger", seconds < 0);
      node.classList.toggle("text-warning-emphasis", seconds >= 0 && seconds <= 86400);
    });
  }
  updateDeadlines();
  window.setInterval(updateDeadlines, 30000);
})();
</script>
@endpush
