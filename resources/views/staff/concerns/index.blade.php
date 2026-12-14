{{-- All concerns with search, status, barangay and category filters. --}}
@extends('layouts.staff')
@section('title', 'Assigned Concerns')
@section('heading', 'Assigned Concerns')
@section('lead', 'Review and track every concern submitted by citizens.')
@section('crumb', 'Assigned Concerns')

@section('content')
@php $cats = config('concerns.categories'); @endphp

<form class="filters sb-filter-bar card" method="GET" action="{{ route('staff.concerns.index') }}">
  <div><label for="fq">Search</label><input type="search" id="fq" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Reference, keyword or barangay"></div>
  <div><label for="fc">Category</label>
    <select class="form-select" id="fc" name="category"><option value="">All categories</option>
      @foreach($cats as $k => $c)@if(($c['selectable'] ?? true) || $k === 'other')<option value="{{ $k }}" @selected(($filters['category'] ?? '') === $k)>{{ $c['label'] }}</option>@endif @endforeach
    </select></div>
  <div><label for="fs">Status</label>
    <select class="form-select" id="fs" name="status"><option value="">All statuses</option>
      @foreach(['Needs review', 'Reviewed', 'Disapproved', 'Unmatched', 'No ordinance found'] as $s)<option @selected(($filters['status'] ?? '') === $s)>{{ $s }}</option>@endforeach
    </select></div>
  <div><label for="fb">Barangay</label>
    <select class="form-select" id="fb" name="barangay"><option value="">All barangays</option>
      @foreach(config('concerns.barangays') as $b)<option value="{{ $b }}" @selected(($filters['barangay'] ?? '') === $b)>{{ $b }}</option>@endforeach
    </select></div>
  <div class="office-queue-toggle">
    <input type="hidden" name="my_office" value="0">
    <input class="office-queue-checkbox" type="checkbox" id="my-office-queue" name="my_office" value="1" @checked($filters['my_office'] ?? false)>
    <label for="my-office-queue">My Office Queue</label>
  </div>
  <div class="office-queue-toggle">
    <input class="office-queue-checkbox" type="checkbox" id="group-by" name="group_by" value="1" @checked($filters['group_by'] ?? false)>
    <label for="group-by">Group by Barangay + Ordinance</label>
  </div>
  <div class="btns"><button class="btn primary" type="submit">Filter</button><a class="btn" href="{{ route('staff.concerns.index') }}">Reset</a></div>
</form>

<section class="card flush assigned-concerns-card">
  <div class="table-card-header">
    <h2>Assigned concerns</h2>
    <x-data-toolbar
      :count="$concerns->total().' records'"
      :csv-url="route('staff.concerns.export-csv', request()->query())"
      :pdf-url="route('staff.concerns.export-pdf', request()->query())"
    />
  </div>
  <div class="table-responsive assigned-concerns-table-container">
    <table class="table victoria-table concern-list-table assigned-concerns-table assigned-concerns-compact-table">
      <caption>Community concerns</caption>
      <colgroup><col style="width:16%"><col style="width:22%"><col style="width:32%"><col style="width:18%"><col style="width:12%"></colgroup>
      <thead><tr><th scope="col">Reference &amp; Date</th><th scope="col">Complainant &amp; Barangay</th><th scope="col">Category</th><th scope="col">Status</th><th scope="col" class="concern-action-heading">Action</th></tr></thead>
      <tbody>
      @php
        $currentGroupKey = null;
      @endphp
      @forelse($concerns as $c)
        @php
          $categoryKey = $c->categoryKeys()[0] ?? 'other';
          $categoryLabel = $cats[$categoryKey]['label'] ?? ucfirst($categoryKey);
          $status = $c->staffStatus();
          $strikeCount = (int) ($c->user?->violation_count ?? 0);
          $topMatch = $c->matches
            ->filter(fn ($match) => $match->ordinance?->isMatchingEligible())
            ->sortByDesc('score')
            ->first();
          $topMatchScore = $topMatch?->percent ?? 0;
          $groupOrdinance = $topMatch?->ordinance ?? $c->matchedOrdinance;
          $groupKey = mb_strtolower(trim((string) $c->barangay)).'|'.($topMatch?->ordinance_id ?? $c->matched_ordinance_id ?? 'none');
          $isOpenUnreviewed = in_array($c->triage_status, ['pending_review', 'in_progress'], true)
            && $c->reviewed_at === null
            && ! in_array($c->decision, ['confirmed', 'rejected'], true);
          $endorsementOffices = ['MENRO', 'Barangay Captain of '.$c->barangay];
          $defaultAssignedOffice = in_array($c->assigned_to, $endorsementOffices, true)
            ? $c->assigned_to
            : $endorsementOffices[0];
          $defaultSlaTier = in_array((int) $c->sla_tier_days, [3, 7, 20], true) ? (int) $c->sla_tier_days : 7;
          $selectedOrdinanceId = $c->matchedOrdinance?->status === 'Active'
            ? $c->matched_ordinance_id
            : ($topMatch?->ordinance?->status === 'Active' ? $topMatch->ordinance_id : null);
        @endphp
        @if(($filters['group_by'] ?? false) && $groupKey !== $currentGroupKey)
          <tr class="concern-group-heading"><th colspan="5">{{ $c->barangay ?: 'Unspecified barangay' }} · {{ $groupOrdinance?->displayLabel() ?: 'No ordinance candidate' }}</th></tr>
          @php
            $currentGroupKey = $groupKey;
          @endphp
        @endif
        <tr>
          <td data-label="Reference &amp; Date">
            <strong class="concern-compact-reference victoria-reference">{{ $c->reference }}</strong>
            <span class="concern-compact-subtext victoria-date">{{ $c->submitted_at?->format('d M Y') ?? '—' }}</span>
          </td>
          <td data-label="Complainant &amp; Barangay">
            <span class="concern-compact-name" title="{{ $c->user?->name ?: 'Unknown complainant' }}">{{ $c->user?->name ?: '—' }}</span>
            <span class="concern-compact-subtext">{{ $c->barangay ?: '—' }}</span>
          </td>
          <td data-label="Category"><span class="concern-compact-category" title="{{ $categoryLabel }}">{{ $categoryLabel }}</span></td>
          <td data-label="Status" class="victoria-status">
            <span class="badge table-status-badge victoria-status-badge {{ $status[1] }}">{{ $status[0] }}</span>
            @if($topMatch?->ordinance && $topMatchScore >= 60)
              <span class="badge victoria-status-badge green concern-wsm-badge" title="{{ $topMatch->ordinance->title }}">{{ $topMatch->ordinance->number ?: 'Ordinance number unavailable' }} — WSM {{ $topMatchScore }}%</span>
            @else
              <span class="badge victoria-status-badge amber concern-wsm-badge">No Automated Match — WSM {{ $topMatchScore }}% (Manual Review)</span>
            @endif
            @if($c->matchedOrdinance)
              <span class="concern-compact-status-detail">Selected: {{ $c->matchedOrdinance->displayLabel() }}</span>
            @elseif($strikeCount > 0)
              <span class="concern-compact-status-detail">Strike {{ $strikeCount }}</span>
            @endif
            @if($c->masterTicket)
              <span class="badge victoria-status-badge gray concern-link-badge">Duplicate of {{ $c->masterTicket->reference }}</span>
            @elseif($c->duplicate_tickets_count > 0)
              <span class="badge victoria-status-badge gray concern-link-badge">{{ $c->duplicate_tickets_count }} linked duplicate{{ $c->duplicate_tickets_count === 1 ? '' : 's' }}</span>
            @endif
          </td>
          <td data-label="Action" class="concern-compact-action">
            <div class="d-inline-flex align-items-center justify-content-end gap-2 text-nowrap">
              <button type="button" class="btn small-btn outline" data-open="concern-detail-{{ $c->id }}">View</button>
              @if($canTriage && $isOpenUnreviewed)
                <button type="button" class="btn small-btn primary" data-open="inspect-concern-{{ $c->id }}">Inspect</button>
              @endif
            </div>
          </td>
        </tr>
      @empty
        <tr><td colspan="5" class="empty">No concerns match your filters.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
  @include('partials.pager', ['p' => $concerns])
</section>

@foreach($concerns as $c)
  @php
    $categoryKey = $c->categoryKeys()[0] ?? 'other';
    $categoryLabel = $cats[$categoryKey]['label'] ?? ucfirst($categoryKey);
    $status = $c->staffStatus();
    $strikeCount = (int) ($c->user?->violation_count ?? 0);
    $topMatch = $c->matches
      ->filter(fn ($match) => $match->ordinance?->isMatchingEligible())
      ->sortByDesc('score')
      ->first();
    $topMatchScore = $topMatch?->percent ?? 0;
    $isOpenUnreviewed = in_array($c->triage_status, ['pending_review', 'in_progress'], true)
      && $c->reviewed_at === null
      && ! in_array($c->decision, ['confirmed', 'rejected'], true);
    $endorsementOffices = ['MENRO', 'Barangay Captain of '.$c->barangay];
    $defaultAssignedOffice = in_array($c->assigned_to, $endorsementOffices, true)
      ? $c->assigned_to
      : $endorsementOffices[0];
    $defaultSlaTier = in_array((int) $c->sla_tier_days, [3, 7, 20], true) ? (int) $c->sla_tier_days : 7;
    $selectedOrdinanceId = $c->matchedOrdinance?->status === 'Active'
      ? $c->matched_ordinance_id
      : ($topMatch?->ordinance?->status === 'Active' ? $topMatch->ordinance_id : null);
    $matchedOrdinance = $c->matchedOrdinance
      ? trim(($c->matchedOrdinance->number ? $c->matchedOrdinance->number.' · ' : '').$c->matchedOrdinance->title)
      : '—';
  @endphp
  <dialog id="concern-detail-{{ $c->id }}" class="dialog concern-quick-view" aria-labelledby="concern-detail-title-{{ $c->id }}">
    <div class="concern-quick-view-header">
      <div>
        <span class="muted small">Concern details</span>
        <h2 id="concern-detail-title-{{ $c->id }}">{{ $c->reference }}</h2>
      </div>
      <button type="button" class="account-edit-close" data-close aria-label="Close concern details">×</button>
    </div>
    <div class="concern-quick-view-body victoria-table">
      <dl>
        <div><dt>Date Submitted</dt><dd class="victoria-date">{{ $c->submitted_at?->format('d M Y, h:i A') ?? '—' }}</dd></div>
        <div><dt>Complainant</dt><dd>{{ $c->user?->name ?: '—' }}</dd></div>
        <div><dt>Barangay</dt><dd>{{ $c->barangay ?: '—' }}</dd></div>
        <div><dt>Category</dt><dd>{{ $categoryLabel }}</dd></div>
        <div><dt>Status</dt><dd class="victoria-status"><span class="badge table-status-badge victoria-status-badge {{ $status[1] }}">{{ $status[0] }}</span></dd></div>
        <div><dt>Specific Location</dt><dd>{{ $c->location ?: 'Not recorded' }}</dd></div>
        <div><dt>Assigned Office</dt><dd class="victoria-assigned-office">{{ $c->assigned_to ?: 'Not assigned' }}</dd></div>
        <div><dt>Matched Ordinance</dt><dd>{{ $matchedOrdinance }}</dd></div>
        <div><dt>Strike Count</dt><dd class="victoria-number">{{ $strikeCount }}</dd></div>
        <div><dt>Date Resolved</dt><dd>{{ $c->resolved_at?->format('d M Y') ?? 'Not resolved' }}</dd></div>
        <div class="concern-quick-view-description"><dt>Description</dt><dd class="victoria-description">{{ $c->description }}</dd></div>
      </dl>
    </div>
    <footer class="concern-quick-view-footer">
      <button type="button" class="btn" data-close>Close</button>
      <a class="btn primary" href="{{ route('staff.concerns.show', $c) }}">Open full record</a>
    </footer>
  </dialog>

  @if($canTriage && $isOpenUnreviewed)
    <dialog id="inspect-concern-{{ $c->id }}" class="dialog concern-quick-view concern-inspect-dialog" aria-labelledby="inspect-concern-title-{{ $c->id }}">
      <div class="concern-quick-view-header">
        <div>
          <span class="muted small">Quick triage · {{ $c->reference }}</span>
          <h2 id="inspect-concern-title-{{ $c->id }}">Inspect concern</h2>
        </div>
        <button type="button" class="account-edit-close" data-close aria-label="Close Inspect">×</button>
      </div>
      <div class="concern-quick-view-body concern-inspect-body">
        <dl>
          <div><dt>Complainant</dt><dd>{{ $c->user?->name ?: 'Unknown complainant' }}</dd></div>
          <div><dt>Barangay</dt><dd>{{ $c->barangay ?: '—' }}</dd></div>
          <div><dt>Category</dt><dd>{{ $categoryLabel }}</dd></div>
          <div><dt>Status</dt><dd>{{ $status[0] }}</dd></div>
          <div class="concern-quick-view-description"><dt>Description</dt><dd>{{ $c->description }}</dd></div>
        </dl>
        @if($c->photo_path)
          <img class="concern-inspect-photo" src="{{ route('staff.concerns.photo', $c) }}" alt="Photo evidence for {{ $c->reference }}">
        @else
          <p class="muted">No photo evidence attached.</p>
        @endif
        <section class="concern-inspect-match" aria-label="Weighted sum model score breakdown">
          <h3>WSM score: {{ $topMatchScore }}%</h3>
          @if($topMatch?->ordinance)
            <p><strong>Candidate:</strong> {{ $topMatch->ordinance->displayLabel() }}</p>
            <ul>
              @foreach($topMatch->reasons ?? [] as $reason)
                @if(is_array($reason))
                  <li>
                    {{ $reason['label'] ?? $reason['criterion'] ?? 'Criterion' }}:
                    {{ ! empty($reason['matched']) ? 'matched' : 'not matched' }}
                    ({{ (int) ($reason['points'] ?? 0) }}/{{ (int) ($reason['weight'] ?? $reason['points'] ?? 0) }} points)
                    @if(! empty($reason['keywords']))
                      — {{ implode(', ', $reason['keywords']) }}
                    @endif
                  </li>
                @endif
              @endforeach
            </ul>
          @else
            <p>No automated ordinance candidate; manual review is required.</p>
          @endif
        </section>

        <div class="concern-inspect-tabs" role="tablist" aria-label="Triage decision">
          <button type="button" class="btn primary" role="tab" aria-selected="true" data-inspect-tab="confirm-{{ $c->id }}">Confirm &amp; Endorse</button>
          <button type="button" class="btn outline" role="tab" aria-selected="false" data-inspect-tab="disapprove-{{ $c->id }}">Disapprove / Reject</button>
        </div>

        <section data-inspect-panel="confirm-{{ $c->id }}">
          <form method="POST" action="{{ route('staff.concerns.decide', $c) }}" class="stack">
            @csrf
            <input type="hidden" name="from_index" value="1">
            <input type="hidden" name="index_query" value="{{ http_build_query(request()->query()) }}">
            <label for="inspect-ordinance-{{ $c->id }}">Active ordinance *</label>
            <select class="form-select" id="inspect-ordinance-{{ $c->id }}" name="ordinance_id" required @disabled($activeOrdinances->isEmpty())>
              <option value="">Choose an active ordinance</option>
              @foreach($activeOrdinances as $ordinance)
                <option value="{{ $ordinance->id }}" @selected((int) $selectedOrdinanceId === (int) $ordinance->id)>{{ $ordinance->displayLabel() }}</option>
              @endforeach
            </select>
            <label for="inspect-assigned-to-{{ $c->id }}">Target office *</label>
            <select class="form-select" id="inspect-assigned-to-{{ $c->id }}" name="assigned_to" required>
              @foreach($endorsementOffices as $office)
                <option value="{{ $office }}" @selected($defaultAssignedOffice === $office)>{{ $office }}</option>
              @endforeach
            </select>
            <label for="inspect-sla-{{ $c->id }}">Resolution target *</label>
            <select class="form-select" id="inspect-sla-{{ $c->id }}" name="sla_tier_days" required>
              @foreach([3, 7, 20] as $days)
                <option value="{{ $days }}" @selected($defaultSlaTier === $days)>{{ $days }} working days</option>
              @endforeach
            </select>
            <label for="inspect-note-{{ $c->id }}">Message *</label>
            <textarea id="inspect-note-{{ $c->id }}" name="note" maxlength="500" required></textarea>
            <button type="submit" name="action" value="confirm" class="btn primary" @disabled($activeOrdinances->isEmpty())>Confirm &amp; Endorse</button>
          </form>
        </section>

        <section data-inspect-panel="disapprove-{{ $c->id }}" hidden>
          <form method="POST" action="{{ route('staff.concerns.disapprove', $c) }}" class="stack" data-inspect-disapprove>
            @csrf
            <input type="hidden" name="from_index" value="1">
            <input type="hidden" name="index_query" value="{{ http_build_query(request()->query()) }}">
            <fieldset class="concern-inspect-categories">
              <legend>Disapproval categories * (select 1–3)</legend>
              @foreach([
                'duplicate' => 'Duplicate concern (No violation)',
                'outside_jurisdiction' => 'Outside municipal jurisdiction (No violation)',
                'incomplete' => 'Incomplete or unclear details (No violation)',
                'sexual_harassment' => 'Sexual harassment / explicit content (Violation)',
                'troll_spam' => 'Trolls / spam / gibberish submission (Violation)',
                'misinformation' => 'Misinformation / false report (Violation)',
              ] as $key => $label)
                <label><input type="checkbox" name="categories[]" value="{{ $key }}"> {{ $label }}</label>
              @endforeach
            </fieldset>
            <div class="callout red" data-inspect-strike-warning hidden><strong>Strike notice:</strong> A selected violation category records one strike.</div>
            <div class="quick-fill-presets" role="group" aria-label="Quick-fill presets">
              <button type="button" class="btn outline" data-inspect-preset-category="duplicate" data-inspect-preset-remarks="Duplicate submission of an already active report for the same location and incident.">Duplicate Report</button>
              <button type="button" class="btn outline" data-inspect-preset-category="incomplete" data-inspect-preset-remarks="Submitted photo or location details are too blurry or incomplete to verify the concern.">Incomplete / Blurry Evidence</button>
              <button type="button" class="btn outline" data-inspect-preset-category="outside_jurisdiction" data-inspect-preset-remarks="Reported concern falls outside the jurisdiction and environmental mandate of MENRO Victoria.">Outside Jurisdiction</button>
              <button type="button" class="btn outline" data-inspect-preset-category="troll_spam" data-inspect-preset-remarks="Verified false, nuisance, or spam submission violating community reporting guidelines.">Spam / False Report (Strike)</button>
            </div>
            <p class="error show" role="alert" data-inspect-preset-error hidden>Select no more than three categories.</p>
            <label for="inspect-remarks-{{ $c->id }}">Reason / Remarks *</label>
            <textarea id="inspect-remarks-{{ $c->id }}" name="remarks" minlength="20" maxlength="2000" required></textarea>
            <div class="hint"><span data-inspect-character-count>0</span> characters · at least 20 required</div>
            <button type="submit" class="btn danger">Confirm disapproval</button>
          </form>
        </section>
      </div>
      <footer class="concern-quick-view-footer">
        <button type="button" class="btn" data-close>Close</button>
      </footer>
    </dialog>
  @endif
@endforeach

@push('head')
  <style>
    .concern-group-heading th{padding:10px 12px;background:#eef2ff;color:#1e293b;text-align:left}
    .concern-wsm-badge,.concern-link-badge{display:block;width:max-content;max-width:100%;margin-top:4px;white-space:normal;text-align:left}
    .concern-inspect-dialog.dialog{width:min(900px,calc(100vw - 32px));max-width:calc(100vw - 32px)}
    .concern-inspect-body{max-height:calc(100vh - 180px)}
    .concern-inspect-photo{display:block;max-width:100%;max-height:320px;margin:12px auto;object-fit:contain}
    .concern-inspect-match{margin:12px 0;padding:12px;border:1px solid var(--line);border-radius:8px}
    .concern-inspect-match h3{margin:0 0 8px;font-size:15px}
    .concern-inspect-match ul{margin:8px 0 0;padding-left:20px}
    .concern-inspect-tabs{display:flex;flex-wrap:wrap;gap:8px;margin:16px 0 12px}
    .concern-inspect-categories{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px;margin:0;padding:10px;border:1px solid var(--line);border-radius:8px}
    .concern-inspect-categories label{font-size:13px}
    @media(max-width:600px){.concern-inspect-categories{grid-template-columns:1fr}}
  </style>
@endpush

@if($canTriage)
  @push('scripts')
    <script>
      (() => {
        const violationCategories = ["sexual_harassment", "troll_spam", "misinformation"];
        document.querySelectorAll(".concern-inspect-dialog").forEach((modal) => {
          const focusActivePanel = () => {
            const activePanel = modal.querySelector("[data-inspect-panel]:not([hidden])");
            activePanel?.querySelector("input:not([type=hidden]):not(:disabled), select:not(:disabled), textarea:not(:disabled)")?.focus();
          };
          modal.addEventListener("toggle", () => {
            if (modal.open) requestAnimationFrame(focusActivePanel);
          });
          document.querySelectorAll(`[data-open="${modal.id}"]`).forEach((trigger) => {
            trigger.addEventListener("click", () => requestAnimationFrame(focusActivePanel));
          });
          modal.querySelectorAll("[data-inspect-tab]").forEach((tab) => {
            tab.addEventListener("click", () => {
              modal.querySelectorAll("[data-inspect-tab]").forEach((item) => {
                item.setAttribute("aria-selected", item === tab ? "true" : "false");
              });
              modal.querySelectorAll("[data-inspect-panel]").forEach((panel) => {
                panel.hidden = panel.dataset.inspectPanel !== tab.dataset.inspectTab;
              });
              focusActivePanel();
            });
          });

          const form = modal.querySelector("[data-inspect-disapprove]");
          if (!form) return;
          const categories = Array.from(form.querySelectorAll('input[name="categories[]"]'));
          const remarks = form.querySelector('textarea[name="remarks"]');
          const counter = form.querySelector("[data-inspect-character-count]");
          const warning = form.querySelector("[data-inspect-strike-warning]");
          const presetError = form.querySelector("[data-inspect-preset-error]");
          const updateCategories = () => {
            const selected = categories.filter((category) => category.checked);
            categories.forEach((category) => {
              category.disabled = selected.length >= 3 && !category.checked;
            });
            if (categories[0]) categories[0].setCustomValidity(selected.length ? "" : "Select at least one category.");
            if (warning) warning.hidden = !selected.some((category) => violationCategories.includes(category.value));
            if (presetError && selected.length < 3) presetError.hidden = true;
          };
          const updateRemarks = () => {
            const length = Array.from((remarks?.value || "").trim()).length;
            if (counter) counter.textContent = String(length);
            remarks?.setCustomValidity(length >= 20 ? "" : "Please provide at least 20 characters.");
          };
          categories.forEach((category) => category.addEventListener("change", updateCategories));
          remarks?.addEventListener("input", updateRemarks);
          form.querySelectorAll("[data-inspect-preset-category]").forEach((button) => {
            button.addEventListener("click", () => {
              const category = categories.find((item) => item.value === button.dataset.inspectPresetCategory);
              const selectedCount = categories.filter((item) => item.checked).length;
              if (!category || (!category.checked && selectedCount >= 3)) {
                if (presetError) presetError.hidden = false;
                return;
              }
              if (!category.checked) category.checked = true;
              category.dispatchEvent(new Event("change", { bubbles: true }));
              if (remarks) {
                remarks.value = button.dataset.inspectPresetRemarks || "";
                remarks.dispatchEvent(new Event("input", { bubbles: true }));
                remarks.focus();
              }
            });
          });
          updateCategories();
          updateRemarks();
        });
      })();
    </script>
  @endpush
@endif
@endsection
