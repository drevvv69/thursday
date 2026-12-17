{{-- All concerns with search, status, barangay and category filters. --}}
@extends('layouts.staff')
@section('title', 'Assigned Concerns')
@section('heading', 'Assigned Concerns')
@section('lead', 'Review and track every concern submitted by citizens.')
@section('crumb', 'Assigned Concerns')

@section('content')
@php
  $cats = config('concerns.categories');
  $statusOptions = [
    'needs_review' => 'Needs review',
    'reviewed' => 'Reviewed',
    'disapproved' => 'Disapproved',
    'no_ordinance' => 'No ordinance found',
  ];
  $pageGroups = $concerns->getCollection()->groupBy(fn ($concern) => $concern->queue_group_key);
@endphp

<form class="filters sb-filter-bar card" method="GET" action="{{ route('staff.concerns.index') }}">
  <div><label for="fq">Search</label><input type="search" id="fq" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Reference, keyword or barangay"></div>
  <div><label for="fc">Category</label>
    <select class="form-select" id="fc" name="category"><option value="">All categories</option>
      @foreach($cats as $k => $c)@if(($c['selectable'] ?? true) || $k === 'other')<option value="{{ $k }}" @selected(($filters['category'] ?? '') === $k)>{{ $c['label'] }}</option>@endif @endforeach
    </select></div>
  <div><label for="fs">Status</label>
    <select class="form-select" id="fs" name="status"><option value="">All statuses</option>
      @foreach($statusOptions as $value => $label)
        <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value || ($filters['status'] ?? '') === $label)>{{ $label }}</option>
      @endforeach
    </select></div>
  <div><label for="fb">Barangay</label>
    <select class="form-select" id="fb" name="barangay"><option value="">All barangays</option>
      @foreach(config('concerns.barangays') as $b)<option value="{{ $b }}" @selected(($filters['barangay'] ?? '') === $b)>{{ $b }}</option>@endforeach
    </select></div>
  <div><label for="date-from">From Date</label><input type="date" id="date-from" name="date_from" value="{{ $filters['date_from'] ?? '' }}"></div>
  <div><label for="date-to">To Date</label><input type="date" id="date-to" name="date_to" value="{{ $filters['date_to'] ?? '' }}"></div>
  <div><label for="concern-sort">Sort</label>
    <select class="form-select" id="concern-sort" name="sort">
      <option value="oldest" @selected(($filters['sort'] ?? 'newest') === 'oldest')>Oldest First (FIFO — EO No. 6)</option>
      <option value="newest" @selected(($filters['sort'] ?? 'newest') === 'newest')>Newest First</option>
    </select>
  </div>
  <div class="office-queue-toggle">
    <input type="hidden" name="my_office" value="0">
    <input class="office-queue-checkbox" type="checkbox" id="my-office-queue" name="my_office" value="1" @checked($filters['my_office'] ?? false)>
    <label for="my-office-queue">My Office Queue</label>
  </div>
  <div class="office-queue-toggle">
    <input class="office-queue-checkbox" type="checkbox" id="group-by" name="group_by" value="1" @checked($filters['group_by'] ?? false)>
    <label for="group-by">Group by Barangay + Ordinance / Category</label>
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
      <colgroup><col style="width:16%"><col style="width:19%"><col style="width:24%"><col style="width:23%"><col style="width:18%"></colgroup>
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
          $highPriorityInspect = $status[0] === 'Needs review' && $topMatchScore >= 60;
          $groupKey = $c->queue_group_key;
          $groupMembers = $pageGroups->get($groupKey, collect());
          $openGroupMembers = $groupMembers->filter(fn ($member) =>
            in_array($member->triage_status, ['pending_review', 'in_progress'], true)
            && $member->reviewed_at === null
            && ! in_array($member->decision, ['confirmed', 'rejected'], true)
          );
          $bulkModalId = 'bulk-endorse-'.substr(sha1((string) $groupKey), 0, 12);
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
          <tr class="concern-group-heading">
            <th colspan="5">
              <div class="concern-group-heading-content">
                <span>{{ $c->barangay ?: 'Unspecified barangay' }} · {{ $c->queue_group_label }}</span>
                @if($canTriage && $openGroupMembers->count() >= 2)
                  <button type="button" class="btn small-btn primary" data-open="{{ $bulkModalId }}">
                    Bulk Endorse Cluster ({{ $openGroupMembers->count() }} open)
                  </button>
                @endif
              </div>
            </th>
          </tr>
          @php
            $currentGroupKey = $groupKey;
          @endphp
        @endif
        <tr data-concern-id="{{ $c->id }}" @class([
          'concern-row-needs-review' => $isOpenUnreviewed && $status[0] === 'Needs review' && $topMatchScore >= 60,
          'concern-row-manual-review' => $isOpenUnreviewed && ($status[0] === 'No ordinance found' || $topMatchScore < 60),
        ])>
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
              @if($canTriage && $isOpenUnreviewed)
                <button type="button" class="btn small-btn concern-action-inspect {{ $highPriorityInspect ? 'concern-action-inspect-priority' : 'concern-action-inspect-manual' }}" data-open="inspect-concern-{{ $c->id }}" data-concern-action="inspect" aria-label="Inspect concern {{ $c->reference }}">
                  <span>Inspect</span><span class="concern-action-arrow" aria-hidden="true">→</span>
                </button>
              @else
                <button type="button" class="btn btn-outline-secondary small-btn concern-action-view" data-open="concern-detail-{{ $c->id }}">View</button>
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

@if(($filters['group_by'] ?? false) && $canTriage)
  @foreach($pageGroups as $groupKey => $groupMembers)
    @php
      $openGroupMembers = $groupMembers->filter(fn ($member) =>
        in_array($member->triage_status, ['pending_review', 'in_progress'], true)
        && $member->reviewed_at === null
        && ! in_array($member->decision, ['confirmed', 'rejected'], true)
      );
      $representative = $groupMembers->first();
      $bulkModalId = 'bulk-endorse-'.substr(sha1((string) $groupKey), 0, 12);
      $bulkOffices = ['MENRO', 'Barangay Captain of '.$representative->barangay];
      $defaultBulkOrdinanceId = $representative->queue_group_type === 'ordinance'
        ? $representative->queue_group_ordinance_id
        : null;
    @endphp
    @if($openGroupMembers->count() >= 2)
      <dialog id="{{ $bulkModalId }}" class="dialog concern-quick-view concern-bulk-endorse-dialog" aria-labelledby="{{ $bulkModalId }}-title">
        <div class="concern-quick-view-header">
          <div>
            <span class="muted small">Bulk endorsement · {{ $openGroupMembers->count() }} open concerns</span>
            <h2 id="{{ $bulkModalId }}-title">{{ $representative->barangay }} · {{ $representative->queue_group_label }}</h2>
          </div>
          <button type="button" class="account-edit-close" data-close aria-label="Close bulk endorsement">×</button>
        </div>
        <div class="concern-quick-view-body">
          <p>These open concerns will be endorsed together:</p>
          <ul class="concern-bulk-endorse-list">
            @foreach($openGroupMembers as $member)
              <li>{{ $member->reference }}</li>
            @endforeach
          </ul>
          <form method="POST" action="{{ route('staff.concerns.bulk-endorse') }}" class="stack">
            @csrf
            <input type="hidden" name="index_query" value="{{ http_build_query(request()->query()) }}">
            @foreach($openGroupMembers as $member)
              <input type="hidden" name="concern_ids[]" value="{{ $member->id }}">
            @endforeach
            <label for="{{ $bulkModalId }}-office">Target office *</label>
            <select class="form-select" id="{{ $bulkModalId }}-office" name="assigned_to" required>
              @foreach($bulkOffices as $office)
                <option value="{{ $office }}" @selected($loop->first)>{{ $office }}</option>
              @endforeach
            </select>
            <label for="{{ $bulkModalId }}-ordinance">Ordinance (optional)</label>
            <select class="form-select" id="{{ $bulkModalId }}-ordinance" name="ordinance_id">
              <option value="">Keep existing match / no ordinance selected</option>
              @foreach($activeOrdinances as $ordinance)
                <option value="{{ $ordinance->id }}" @selected((int) $defaultBulkOrdinanceId === (int) $ordinance->id)>{{ $ordinance->displayLabel() }}</option>
              @endforeach
            </select>
            <label for="{{ $bulkModalId }}-sla">SLA working days *</label>
            <select class="form-select" id="{{ $bulkModalId }}-sla" name="sla_tier_days" required>
              @foreach([3, 7, 20] as $days)
                <option value="{{ $days }}" @selected($days === 7)>{{ $days }} working days</option>
              @endforeach
            </select>
            <label for="{{ $bulkModalId }}-remarks">Remarks (optional)</label>
            <textarea id="{{ $bulkModalId }}-remarks" name="remarks" maxlength="500"></textarea>
            <button type="submit" class="btn primary">Endorse {{ $openGroupMembers->count() }} concerns</button>
          </form>
        </div>
      </dialog>
    @endif
  @endforeach
@endif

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
    <dialog id="inspect-concern-{{ $c->id }}" class="dialog concern-quick-view concern-inspect-dialog" data-concern-id="{{ $c->id }}" data-category="{{ $categoryKey }}" aria-labelledby="inspect-concern-title-{{ $c->id }}">
      <header class="concern-inspect-header">
        <h2 id="inspect-concern-title-{{ $c->id }}">{{ $c->reference }}</h2>
        <div class="concern-inspect-nav">
          <span class="concern-inspect-position" data-inspect-position></span>
          <button type="button" class="btn outline concern-inspect-nav-btn" data-inspect-prev aria-label="Previous concern" title="Previous concern (Left Arrow)">← Prev</button>
          <button type="button" class="btn outline concern-inspect-nav-btn" data-inspect-next aria-label="Next concern" title="Next concern (Right Arrow)">Next →</button>
          <a class="btn btn-sm btn-outline-secondary concern-inspect-record-link" href="{{ route('staff.concerns.show', $c) }}" target="_blank" rel="noopener">Open full record ↗</a>
          <button type="button" class="account-edit-close" data-close aria-label="Close Inspect">×</button>
        </div>
      </header>
      <div class="concern-quick-view-body concern-inspect-body">
          <section class="concern-inspect-evidence" aria-label="Concern evidence and ordinance match">
            <dl class="concern-inspect-meta">
              <div><dt>Complainant</dt><dd>{{ $c->user?->name ?: 'Unknown complainant' }}</dd></div>
              <div><dt>Barangay</dt><dd>{{ $c->barangay ?: '—' }}</dd></div>
              <div><dt>Category</dt><dd class="concern-inspect-category">{{ $categoryLabel }}</dd></div>
              <div><dt>Status</dt><dd>{{ $status[0] }}</dd></div>
            </dl>
            <section class="concern-inspect-description" aria-label="Citizen report description">
              <h3>Description</h3>
              <p title="{{ $c->description }}">{{ $c->description }}</p>
              @if($c->latitude !== null || $c->longitude !== null)
                <small class="concern-inspect-gps">GPS: {{ $c->latitude ?? '—' }}, {{ $c->longitude ?? '—' }}</small>
              @endif
            </section>
            @if($c->photo_path)
              <a class="concern-inspect-photo-link" href="{{ route('staff.concerns.photo', $c) }}" target="_blank" rel="noopener" aria-label="Open full-size photo evidence for {{ $c->reference }}">
                <img class="concern-inspect-photo" src="{{ route('staff.concerns.photo', $c) }}" alt="Photo evidence for {{ $c->reference }}">
              </a>
            @else
              <div class="concern-inspect-photo-empty">No photo evidence attached.</div>
            @endif
          </section>

          <section class="concern-inspect-actions" aria-label="Concern decision">
            <section class="concern-inspect-match" aria-label="Weighted sum model score breakdown">
              <h3><span>WSM Score Breakdown</span><strong class="concern-inspect-score-badge {{ $topMatch && $topMatchScore >= 60 ? 'is-qualified' : 'is-below-threshold' }}">{{ $topMatch ? $topMatchScore.'%' : 'N/A' }}</strong></h3>
              @if($topMatch?->ordinance)
                <p class="concern-inspect-candidate" title="{{ $topMatch->ordinance->displayLabel() }}"><strong>Candidate:</strong> {{ $topMatch->ordinance->displayLabel() }}</p>
                <ul>
                  @foreach($topMatch->reasons ?? [] as $reason)
                    @if(is_array($reason))
                      @php
                        $criterion = $reason['criterion'] ?? '';
                        $reasonLabel = [
                          'category_alignment' => 'Category Alignment',
                          'keyword_textual_overlap' => 'Keyword Overlap',
                          'active_regulatory_scope' => 'Regulatory Scope',
                        ][$criterion] ?? ($reason['label'] ?? $criterion);
                        $matchedKeywords = collect((array) ($reason['keywords'] ?? []))
                          ->map(fn ($keyword) => \App\Services\OrdinanceMatcher::normalizeText((string) $keyword))
                          ->all();
                        $matchedKeywordSlots = $criterion === 'keyword_textual_overlap'
                          ? collect($topMatch->ordinance->keywordEntries)
                            ->filter(fn ($entry) => in_array(
                              \App\Services\OrdinanceMatcher::normalizeText((string) $entry->keyword),
                              $matchedKeywords,
                              true,
                            ))
                            ->pluck('word_type')
                            ->unique()
                            ->map(fn ($wordType) => [
                              'label' => config('ordinance_matching.word_type_labels.'.$wordType, ucfirst($wordType)),
                              'points' => (int) config('ordinance_matching.word_type_weights.'.$wordType, 0),
                            ])
                          : collect();
                      @endphp
                      <li title="{{ $criterion === 'keyword_textual_overlap' && $matchedKeywordSlots->isNotEmpty() ? 'Matched: '.$matchedKeywordSlots->map(fn ($slot) => $slot['label'].' (+'.$slot['points'].')')->implode(', ') : (! empty($reason['keywords']) ? implode(', ', $reason['keywords']) : '') }}">
                        <span>
                          {{ $reasonLabel }}
                        </span>
                        <strong>{{ (int) ($reason['points'] ?? 0) }}/{{ (int) ($reason['weight'] ?? $reason['points'] ?? 0) }}</strong>
                      </li>
                    @endif
                  @endforeach
                </ul>
              @else
                <p class="concern-inspect-no-match">No automated ordinance candidate; manual review is required.</p>
                <ul>
                  <li><span>Category Alignment</span><strong>—/40</strong></li>
                  <li><span>Keyword Overlap</span><strong>—/40</strong></li>
                  <li><span>Regulatory Scope</span><strong>—/20</strong></li>
                </ul>
              @endif
            </section>

            <div class="concern-inspect-submit-error" role="alert" data-inspect-submit-error hidden></div>
            <form id="inspect-confirm-form-{{ $c->id }}" method="POST" action="{{ route('staff.concerns.decide', $c) }}" class="concern-inspect-form" data-inspect-confirm>
              @csrf
              <input type="hidden" name="from_index" value="1">
              <input type="hidden" name="index_query" value="{{ http_build_query(request()->query()) }}">
              <input type="hidden" name="assigned_to" value="MENRO">
              <input type="hidden" name="target_office" value="MENRO">
              <div class="concern-inspect-fields-row">
                <div class="concern-inspect-field">
                  <label for="inspect-ordinance-{{ $c->id }}">Active ordinance *</label>
                  <select class="form-select" id="inspect-ordinance-{{ $c->id }}" name="ordinance_id" required @disabled($activeOrdinances->isEmpty())>
                    <option value="">Choose an active ordinance</option>
                    @foreach($activeOrdinances as $ordinance)
                      <option value="{{ $ordinance->id }}" @selected((int) $selectedOrdinanceId === (int) $ordinance->id)>{{ $ordinance->displayLabel() }}</option>
                    @endforeach
                  </select>
                </div>
                <div class="concern-inspect-field">
                  <label for="inspect-sla-{{ $c->id }}">Resolution target *</label>
                  <select class="form-select" id="inspect-sla-{{ $c->id }}" name="sla_tier_days" required>
                    @foreach([3, 7, 20] as $days)
                      <option value="{{ $days }}" @selected($defaultSlaTier === $days)>{{ $days }} working days</option>
                    @endforeach
                  </select>
                  <small class="concern-inspect-sla-hint">Suggested RA 11032 SLA based on category complexity — verify against photo evidence.</small>
                </div>
              </div>
              <label for="inspect-note-{{ $c->id }}">Message *</label>
              <div class="quick-fill-presets concern-inspect-presets" role="group" aria-label="Quick-approve message presets">
                <button type="button" class="btn outline" data-inspect-preset-note="Report verified. Endorsed to the assigned office for on-site inspection and action within the prescribed RA 11032 SLA.">Standard Field Dispatch</button>
                <button type="button" class="btn outline" data-inspect-preset-note="The reported condition is supported by the selected ordinance. The assigned office shall inspect the site and take appropriate enforcement action within the prescribed SLA.">Ordinance Enforcement</button>
                <button type="button" class="btn outline" data-inspect-preset-note="The report is endorsed for service assessment and corrective action. Please prioritize a practical, non-punitive response within the prescribed RA 11032 SLA.">Non-Punitive Public Service</button>
                <button type="button" class="btn outline" data-inspect-preset-note="The concern is endorsed to the assigned office for coordination with the concerned barangay, site verification, and timely action within the prescribed RA 11032 SLA.">Barangay Coordination</button>
              </div>
              <textarea id="inspect-note-{{ $c->id }}" name="note" rows="4" maxlength="500" required></textarea>
            </form>

            <form id="inspect-disapprove-form-{{ $c->id }}" method="POST" action="{{ route('staff.concerns.disapprove', $c) }}" class="concern-inspect-form concern-inspect-disapprove" data-inspect-disapprove hidden>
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
              <div class="quick-fill-presets concern-inspect-presets" role="group" aria-label="Quick-reject presets">
                <button type="button" class="btn outline" data-inspect-preset-category="duplicate" data-inspect-preset-remarks="Duplicate submission of an already active report for the same location and incident.">Duplicate</button>
                <button type="button" class="btn outline" data-inspect-preset-category="incomplete" data-inspect-preset-remarks="Submitted photo or location details are too blurry or incomplete to verify the concern.">Incomplete / Blurry</button>
                <button type="button" class="btn outline" data-inspect-preset-category="outside_jurisdiction" data-inspect-preset-remarks="Reported concern falls outside the jurisdiction and environmental mandate of MENRO Victoria.">Outside Jurisdiction</button>
                <button type="button" class="btn outline" data-inspect-preset-category="troll_spam" data-inspect-preset-remarks="Verified false, nuisance, or spam submission violating community reporting guidelines.">Spam / False Report</button>
              </div>
              <p class="error show" role="alert" data-inspect-preset-error hidden>Select no more than three categories.</p>
              <label for="inspect-remarks-{{ $c->id }}">Reason / Remarks *</label>
              <textarea id="inspect-remarks-{{ $c->id }}" name="remarks" rows="2" minlength="20" maxlength="2000" required></textarea>
              <div class="hint"><span data-inspect-character-count>0</span> characters · at least 20 required</div>
            </form>

            <div class="concern-inspect-action-bar">
              <button type="submit" form="inspect-confirm-form-{{ $c->id }}" name="action" value="confirm" class="btn primary" data-inspect-confirm-button data-confirm-disabled="{{ $activeOrdinances->isEmpty() ? '1' : '0' }}" @disabled($activeOrdinances->isEmpty())>Confirm &amp; Endorse</button>
              <button type="button" class="btn danger" data-inspect-reject-toggle aria-controls="inspect-disapprove-form-{{ $c->id }}" aria-expanded="false">Disapprove / Reject</button>
            </div>
          </section>
      </div>
    </dialog>
  @endif
@endforeach

@push('head')
  <style>
    .concern-group-heading th{padding:10px 12px;background:#eef2ff;color:#1e293b;text-align:left}
    .concern-group-heading-content{display:flex;align-items:center;justify-content:space-between;gap:12px}
    .concern-bulk-endorse-dialog.dialog{width:min(560px,calc(100vw - 32px));max-width:calc(100vw - 32px)}
    .concern-bulk-endorse-list{display:flex;flex-wrap:wrap;gap:6px 18px;margin:0 0 16px;padding-left:20px}
    .concern-wsm-badge,.concern-link-badge{display:block;width:max-content;max-width:100%;margin-top:4px;white-space:normal;text-align:left}
    .assigned-concerns-compact-table tbody tr[data-concern-id]>td{background:#ffffff}
    .assigned-concerns-compact-table tbody tr[data-concern-id]:hover>td{background:#f8fafc}
    .assigned-concerns-compact-table tbody tr.concern-row-needs-review>td:first-child{border-left:3px solid #f59e0b}
    .assigned-concerns-compact-table tbody tr.concern-row-manual-review>td:first-child{border-left:3px solid #64748b}
    .assigned-concerns-compact-table .concern-compact-action .concern-action-inspect{display:inline-flex;min-height:38px;align-items:center;justify-content:center;gap:6px;padding:8px 13px;border:1px solid transparent;border-radius:8px;font-size:.8rem;font-weight:700;line-height:1.2;text-decoration:none;transition:background-color .15s ease,border-color .15s ease,box-shadow .15s ease}
    .assigned-concerns-compact-table .concern-compact-action .concern-action-inspect-priority{border-color:#0f172a;background:#0f172a;color:#ffffff;box-shadow:0 2px 6px rgba(15,23,42,.16)}
    .assigned-concerns-compact-table .concern-compact-action .concern-action-inspect-priority:hover{border-color:#1e293b;background:#1e293b;box-shadow:0 3px 8px rgba(15,23,42,.2)}
    .assigned-concerns-compact-table .concern-compact-action .concern-action-inspect-manual{border-color:#93c5fd;background:#eff6ff;color:#1d4ed8}
    .assigned-concerns-compact-table .concern-compact-action .concern-action-inspect-manual:hover{border-color:#60a5fa;background:#dbeafe}
    .assigned-concerns-compact-table .concern-compact-action .concern-action-inspect:focus-visible{outline:3px solid #60a5fa;outline-offset:2px}
    .assigned-concerns-compact-table .concern-compact-action .concern-action-view{border:1px solid #cbd5e1;background:#ffffff;color:#475569}
    .assigned-concerns-compact-table .concern-compact-action .concern-action-view:hover{background:#f8fafc}
    /* === Inspect Modal — Exact Mockup Layout & Zoom-Safe Override === */
    dialog.concern-inspect-dialog.dialog {
      box-sizing: border-box !important;
      width: min(1200px, 94vw) !important;
      max-width: 1200px !important;
      height: auto !important;
      max-height: 92vh !important;
      margin: auto !important;
      padding: 20px 26px 22px !important;
      border: 0 !important;
      border-radius: 14px !important;
      background: #ffffff !important;
      box-shadow: 0 24px 60px rgba(15, 23, 42, 0.28) !important;
      flex-direction: column !important;
      overflow: hidden !important;
    }
    dialog.concern-inspect-dialog[open] {
      display: flex !important;
    }
    .concern-inspect-header {
      display: flex;
      flex: none;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      padding: 0 0 14px;
      margin-bottom: 16px;
      border-bottom: 1px solid #f1f5f9;
    }
    .concern-inspect-header h2 {
      margin: 0;
      color: #0f172a;
      font-size: 1.25rem;
      font-weight: 700;
      letter-spacing: -0.01em;
      line-height: 1.2;
    }
    .concern-inspect-nav {
      display: inline-flex;
      align-items: center;
      gap: 8px;
    }
    .concern-inspect-position {
      margin-right: 4px;
      color: #64748b;
      font-size: 0.78rem;
      font-weight: 600;
      font-variant-numeric: tabular-nums;
    }
    .concern-inspect-nav .concern-inspect-nav-btn {
      height: 30px;
      min-height: 30px;
      padding: 0 10px;
      border: 1px solid #cbd5e1;
      border-radius: 7px;
      background: #ffffff;
      color: #0f172a;
      font-size: 0.78rem;
      font-weight: 600;
      line-height: 1.2;
      white-space: nowrap;
    }
    .concern-inspect-nav-btn:disabled {
      cursor: not-allowed;
      opacity: 0.5;
    }
    .concern-inspect-header .account-edit-close {
      flex: none;
      width: 32px;
      height: 32px;
      border: 0;
      background: transparent;
      color: #64748b;
      font-size: 1.35rem;
      line-height: 1;
      cursor: pointer;
    }
    .concern-inspect-submit-error {
      flex: none;
      padding: 9px 12px;
      border: 1px solid #fecaca;
      border-radius: 8px;
      background: #fef2f2;
      color: #991b1b;
      font-size: 0.82rem;
      line-height: 1.4;
    }
    .concern-inspect-body {
      box-sizing: border-box;
      flex: 1 1 auto;
      min-height: 0;
      max-height: none !important;
      display: grid;
      grid-template-columns: minmax(0, 1fr) minmax(0, 1.06fr);
      gap: 24px;
      padding: 0 !important;
      overflow-y: auto;
    }
    .concern-inspect-evidence {
      display: flex;
      flex-direction: column;
      gap: 14px;
      min-width: 0;
      min-height: 0;
    }
    .concern-inspect-meta {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 14px 20px;
      margin: 0;
    }
    .concern-inspect-meta > div {
      min-width: 0;
    }
    .concern-inspect-meta dt {
      margin: 0 0 3px;
      color: #64748b;
      font-size: 0.72rem;
      font-weight: 700;
      letter-spacing: 0.04em;
      text-transform: uppercase;
    }
    .concern-inspect-meta dd {
      margin: 0;
      color: #1e293b;
      font-size: 0.92rem;
      font-weight: 500;
      line-height: 1.35;
      overflow-wrap: anywhere;
    }
    .concern-inspect-description {
      padding: 0;
      color: #0f172a;
    }
    .concern-inspect-description h3 {
      margin: 0 0 4px;
      color: #64748b;
      font-size: 0.72rem;
      font-weight: 700;
      letter-spacing: 0.04em;
      text-transform: uppercase;
    }
    .concern-inspect-description p {
      margin: 0;
      color: #1e293b;
      font-size: 0.88rem;
      line-height: 1.45;
      white-space: pre-wrap;
      overflow-wrap: anywhere;
    }
    .concern-inspect-gps {
      display: block;
      margin-top: 4px;
      color: #64748b;
      font-size: 0.76rem;
      line-height: 1.3;
    }
    .concern-inspect-photo-link,
    .concern-inspect-photo-empty {
      position: relative;
      display: flex;
      align-items: center;
      justify-content: center;
      box-sizing: border-box;
      flex: 1 1 auto;
      width: 100%;
      height: 330px;
      min-height: 315px;
      max-height: 345px;
      margin-top: auto;
      overflow: hidden;
      border: 0;
      border-radius: 4px;
      background: #d9d9d9;
    }
    .concern-inspect-photo-link {
      cursor: zoom-in;
    }
    .concern-inspect-photo {
      display: block;
      width: 100%;
      height: 100%;
      object-fit: contain;
      background: #d9d9d9;
    }
    .concern-inspect-photo-empty {
      color: #475569;
      font-size: 0.85rem;
    }
    .concern-inspect-actions {
      display: flex;
      flex-direction: column;
      height: 100%;
      gap: 12px;
      min-width: 0;
      min-height: 0;
      overflow: hidden;
    }
    .concern-inspect-match {
      flex: none;
      margin: 0;
      padding: 12px 14px;
      border: 1px solid #e2e8f0;
      border-radius: 10px;
      background: #ffffff;
    }
    .concern-inspect-match h3 {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 8px;
      margin: 0 0 6px;
      color: #0f172a;
      font-size: 0.86rem;
      font-weight: 700;
    }
    .concern-inspect-score-badge {
      padding: 3px 9px;
      border-radius: 999px;
      font-size: 0.75rem;
      font-weight: 700;
    }
    .concern-inspect-score-badge.is-qualified {
      background: #dcfce7;
      color: #166534;
    }
    .concern-inspect-score-badge.is-below-threshold {
      background: #fef3c7;
      color: #92400e;
    }
    .concern-inspect-candidate,
    .concern-inspect-no-match {
      margin: 0 0 8px;
      color: #334155;
      font-size: 0.76rem;
      line-height: 1.35;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    .concern-inspect-match ul {
      display: grid;
      gap: 5px;
      margin: 0;
      padding: 0;
      list-style: none;
    }
    .concern-inspect-match li {
      display: grid;
      grid-template-columns: minmax(0, 1fr) auto;
      align-items: center;
      gap: 12px;
      padding-top: 5px;
      border-top: 1px solid #f1f5f9;
      color: #334155;
      font-size: 0.78rem;
      line-height: 1.25;
    }
    .concern-inspect-match li strong {
      color: #0f172a;
      font-size: 0.78rem;
      font-weight: 700;
      font-variant-numeric: tabular-nums;
    }
    .concern-inspect-form {
      display: flex;
      flex: 1 1 auto;
      flex-direction: column;
      gap: 10px;
      min-width: 0;
      min-height: 0;
      overflow-y: auto;
      padding-right: 4px;
    }
    .concern-inspect-form[hidden] {
      display: none !important;
    }
    .concern-inspect-form > label,
    .concern-inspect-field label {
      display: block;
      margin: 0;
      color: #0f172a;
      font-size: 0.78rem;
      font-weight: 700;
      line-height: 1.2;
    }
    .concern-inspect-fields-row {
      display: grid;
      grid-template-columns: minmax(0, 1.35fr) minmax(0, 1fr);
      gap: 10px;
    }
    .concern-inspect-field {
      display: grid;
      gap: 4px;
      min-width: 0;
    }
    .concern-inspect-sla-hint {
      color: #64748b;
      font-size: 0.7rem;
      line-height: 1.3;
    }
    .concern-inspect-form select {
      box-sizing: border-box;
      width: 100%;
      height: 38px;
      min-height: 38px;
      padding: 0 10px;
      border: 1px solid #cbd5e1;
      border-radius: 8px;
      background-color: #ffffff;
      color: #0f172a;
      font-size: 0.82rem;
    }
    .concern-inspect-presets {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 8px;
      margin: 0;
    }
    .concern-inspect-presets .btn {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      min-height: 36px;
      padding: 6px 10px;
      border: 1px solid #334155;
      border-radius: 8px;
      background: #ffffff;
      color: #0f172a;
      font-size: 0.78rem;
      font-weight: 600;
      line-height: 1.2;
      white-space: nowrap;
    }
    .concern-inspect-presets .btn:hover {
      background: #f8fafc;
    }
    .concern-inspect-form textarea {
      box-sizing: border-box;
      width: 100%;
      height: 105px;
      min-height: 100px;
      max-height: 115px;
      padding: 10px 12px;
      border: 1px solid #cbd5e1;
      border-radius: 8px;
      color: #0f172a;
      font-size: 0.85rem;
      line-height: 1.4;
      resize: none;
    }
    .concern-inspect-action-bar {
      display: grid;
      flex: none;
      grid-template-columns: 1.15fr 1fr;
      gap: 12px;
      margin-top: auto;
    }
    .concern-inspect-action-bar .btn {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      height: 40px;
      min-height: 40px;
      padding: 0 14px;
      border-radius: 8px;
      font-size: 0.84rem;
      font-weight: 600;
      line-height: 1.2;
      white-space: nowrap;
    }
    .concern-inspect-action-bar .btn.primary {
      border: 1px solid #0f172a;
      background: #0f172a;
      color: #ffffff;
    }
    .concern-inspect-action-bar .btn.danger {
      border: 1px solid #dc2626;
      background: #dc2626;
      color: #ffffff;
    }
    .concern-inspect-action-bar .btn.danger:hover {
      border-color: #b91c1c;
      background: #b91c1c;
    }
    .concern-inspect-categories {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 3px 8px;
      margin: 0;
      padding: 6px 8px;
      border: 1px solid #cbd5e1;
      border-radius: 8px;
    }
    .concern-inspect-disapprove textarea {
      height: 68px;
      min-height: 68px;
      max-height: 76px;
    }
    .concern-inspect-categories legend {
      padding: 0 4px;
      font-size: 0.75rem;
      font-weight: 700;
    }
    .concern-inspect-categories label {
      font-size: 0.76rem;
      line-height: 1.25;
    }
    .concern-inspect-form .callout {
      margin: 0;
      padding: 6px 10px;
      font-size: 0.76rem;
    }
    .concern-inspect-form .error,
    .concern-inspect-form .hint {
      margin: 0;
      font-size: 0.74rem;
    }
    @media (min-width: 769px) {
      .concern-inspect-body {
        overflow: visible;
      }
    }
    @media (max-width: 768px) {
      dialog.concern-inspect-dialog.dialog {
        width: 95vw !important;
        max-height: 92vh !important;
        padding: 18px !important;
      }
      .concern-inspect-body {
        grid-template-columns: minmax(0, 1fr);
        gap: 18px;
      }
      .concern-inspect-photo-link,
      .concern-inspect-photo-empty {
        height: 220px;
        min-height: 220px;
      }
    }
  </style>
@endpush

@if($canTriage)
  @push('scripts')
    <script>
      (() => {
        const violationCategories = ["sexual_harassment", "troll_spam", "misinformation"];
        document.querySelectorAll(".concern-inspect-dialog").forEach((modal) => {
          const confirmForm = modal.querySelector("[data-inspect-confirm]");
          const rejectForm = modal.querySelector("[data-inspect-disapprove]");
          const confirmButton = modal.querySelector("[data-inspect-confirm-button]");
          const rejectButton = modal.querySelector("[data-inspect-reject-toggle]");
          const previousButton = modal.querySelector("[data-inspect-prev]");
          const nextButton = modal.querySelector("[data-inspect-next]");
          const errorBanner = modal.querySelector("[data-inspect-submit-error]");
          const resolutionTarget = confirmForm?.querySelector('select[name="sla_tier_days"]');
          const suggestResolutionTarget = () => {
            if (!resolutionTarget || modal.dataset.slaSuggested === "true") return;

            const category = modal.dataset.category || "";
            const description = modal.querySelector(".concern-inspect-description p")?.textContent || "";
            const hasSevereIndicator = /\b(?:toxic|hazardous|chemical|collapsed|encroachment|school|creek|bulk(?:y)?)\b/i.test(description);
            let suggestedDays = 7;

            if (hasSevereIndicator || category === "fire") {
              suggestedDays = 20;
            } else if (["litter", "collection"].includes(category)) {
              suggestedDays = 3;
            } else if (["dumping", "flood", "health"].includes(category)) {
              suggestedDays = 7;
            }

            resolutionTarget.value = String(suggestedDays);
            modal.dataset.slaSuggested = "true";
          };
          const activeForm = () => modal.querySelector("[data-inspect-confirm]:not([hidden]), [data-inspect-disapprove]:not([hidden])");
          const focusActiveForm = () => {
            activeForm()?.querySelector("input:not([type=hidden]):not(:disabled), select:not(:disabled), textarea:not(:disabled)")?.focus();
          };
          const activeInspectDialogs = () => Array.from(document.querySelectorAll(".concern-inspect-dialog"))
            .filter((candidate) => candidate.dataset.processed !== "true" && !candidate.hidden);
          const updateQueueNavigation = () => {
            const dialogs = activeInspectDialogs();
            dialogs.forEach((candidate, index) => {
              const position = candidate.querySelector("[data-inspect-position]");
              const previous = candidate.querySelector("[data-inspect-prev]");
              const next = candidate.querySelector("[data-inspect-next]");
              if (position) position.textContent = `${index + 1} of ${dialogs.length}`;
              if (previous) previous.disabled = index === 0;
              if (next) next.disabled = index === dialogs.length - 1;
            });
          };
          const navigateToAdjacent = (direction) => {
            const dialogs = activeInspectDialogs();
            const currentIndex = dialogs.indexOf(modal);
            const target = dialogs[currentIndex + direction];
            if (!target) return;
            const targetConfirmButton = target.querySelector("[data-inspect-confirm-button]");
            if (targetConfirmButton?.type === "button") targetConfirmButton.click();
            modal.close();
            target.showModal();
          };
          const notify = (message, type = "success") => {
            if (typeof window.UI?.toast === "function") {
              window.UI.toast(message, type);
            } else if (type === "error") {
              console.error(message);
            } else {
              console.info(message);
            }
          };
          const updateRecordCount = () => {
            const count = document.querySelector(".data-toolbar-count");
            const match = count?.textContent.match(/^(\d+)/);
            if (count && match) {
              count.textContent = count.textContent.replace(/^\d+/, String(Math.max(0, Number(match[1]) - 1)));
            }
          };
          const advanceToNextModal = () => {
            const dialogs = Array.from(document.querySelectorAll(".concern-inspect-dialog"));
            const currentIndex = dialogs.indexOf(modal);
            const next = [...dialogs.slice(currentIndex + 1), ...dialogs.slice(0, currentIndex)]
              .find((candidate) => candidate.dataset.processed !== "true" && !candidate.hidden && !candidate.open);
            if (next) {
              next.showModal();
              return;
            }
            notify("All visible unreviewed concerns processed");
          };
          const updateConcernRow = (statusLabel) => {
            const row = Array.from(document.querySelectorAll(".assigned-concerns-table tbody tr[data-concern-id]"))
              .find((candidate) => candidate.dataset.concernId === modal.dataset.concernId);
            if (!row) return;
            const statusBadge = row.querySelector(".table-status-badge");
            if (statusBadge) {
              statusBadge.textContent = statusLabel;
              statusBadge.classList.remove("red", "amber", "gray", "green");
              statusBadge.classList.add(statusLabel === "Disapproved" ? "red" : "green");
            }
            row.classList.remove("concern-row-needs-review", "concern-row-manual-review");
            row.querySelectorAll("[data-open]").forEach((button) => {
              if (button.dataset.open === modal.id && button.dataset.concernAction === "inspect") button.remove();
            });
          };
          const submitInspectForm = async (form, submitter) => {
            if (form.dataset.ajaxSubmitting === "true") return;
            form.dataset.ajaxSubmitting = "true";
            form.setAttribute("aria-busy", "true");
            modal.setAttribute("aria-busy", "true");
            if (errorBanner) {
              errorBanner.hidden = true;
              errorBanner.textContent = "";
            }
            const wasDisabled = submitter instanceof HTMLButtonElement || submitter instanceof HTMLInputElement
              ? submitter.disabled
              : null;
            if (wasDisabled !== null) submitter.disabled = true;

            try {
              const formData = new FormData(form);
              if (form === confirmForm) formData.set("action", "confirm");
              const actionUrl = form.getAttribute("action");
              if (!actionUrl) throw new Error("The decision form has no submission URL.");
              const response = await fetch(actionUrl, {
                method: "POST",
                body: formData,
                headers: {
                  "X-Requested-With": "XMLHttpRequest",
                  "Accept": "application/json",
                },
              });
              let result;
              try {
                result = await response.json();
              } catch {
                result = null;
              }
              if (!response.ok || result?.ok !== true) {
                const validationErrors = Object.values(result?.errors || {}).flat().join(" ");
                throw new Error(result?.message || validationErrors || `Unable to save the decision (HTTP ${response.status}).`);
              }

              updateConcernRow(result.status_label);
              updateRecordCount();
              modal.dataset.processed = "true";
              updateQueueNavigation();
              if (modal.open) modal.close();
              advanceToNextModal();
            } catch (error) {
              const message = error instanceof Error ? error.message : "Unable to save the decision. Please try again.";
              if (errorBanner) {
                errorBanner.textContent = message;
                errorBanner.hidden = false;
              } else {
                notify(message, "error");
              }
            } finally {
              delete form.dataset.ajaxSubmitting;
              form.removeAttribute("aria-busy");
              modal.removeAttribute("aria-busy");
              if (wasDisabled !== null && submitter?.isConnected) submitter.disabled = wasDisabled;
            }
          };
          [confirmForm, rejectForm].forEach((form) => {
            form?.addEventListener("submit", (event) => {
              event.preventDefault();
              submitInspectForm(form, event.submitter);
            });
          });
          modal.addEventListener("keydown", (event) => {
            if (!modal.open || event.isComposing) return;
            if (!event.ctrlKey && !event.metaKey
              && !(event.target instanceof HTMLTextAreaElement)
              && !(event.target instanceof HTMLInputElement)
              && !(event.target instanceof HTMLSelectElement)) {
              if (event.key === "ArrowLeft" && previousButton && !previousButton.disabled) {
                event.preventDefault();
                navigateToAdjacent(-1);
                return;
              }
              if (event.key === "ArrowRight" && nextButton && !nextButton.disabled) {
                event.preventDefault();
                navigateToAdjacent(1);
                return;
              }
            }
            if ((event.ctrlKey || event.metaKey) && event.key === "Enter") {
              const form = activeForm();
              if (!form) return;
              event.preventDefault();
              const submitter = form === confirmForm ? confirmButton : rejectButton;
              if (submitter && !submitter.disabled) form.requestSubmit(submitter);
              return;
            }
            if (event.ctrlKey || event.metaKey || event.altKey
              || event.target instanceof HTMLTextAreaElement
              || event.target instanceof HTMLInputElement
              || !/^[1-4]$/.test(event.key)) return;
            const presets = activeForm()?.querySelectorAll("[data-inspect-preset-note], [data-inspect-preset-category]");
            presets?.[Number(event.key) - 1]?.click();
          });
          modal.addEventListener("toggle", () => {
            if (modal.open) {
              suggestResolutionTarget();
              updateQueueNavigation();
              requestAnimationFrame(focusActiveForm);
            }
          });
          document.querySelectorAll(`[data-open="${modal.id}"]`).forEach((trigger) => {
            trigger.addEventListener("click", () => requestAnimationFrame(focusActiveForm));
          });

          modal.querySelectorAll("[data-inspect-preset-note]").forEach((button) => {
            button.addEventListener("click", () => {
              const message = button.closest("form")?.querySelector('textarea[name="note"]');
              if (!message) return;
              message.value = button.dataset.inspectPresetNote || "";
              message.dispatchEvent(new Event("input", { bubbles: true }));
              message.focus();
            });
          });

          const setRejectMode = (enabled) => {
            if (!confirmForm || !rejectForm || !confirmButton || !rejectButton) return;
            confirmForm.hidden = enabled;
            rejectForm.hidden = !enabled;
            rejectButton.dataset.mode = enabled ? "reject" : "confirm";
            if (enabled) {
              confirmButton.type = "button";
              confirmButton.removeAttribute("form");
              confirmButton.disabled = false;
              confirmButton.textContent = "Back to Endorsement";
              rejectButton.type = "submit";
              rejectButton.setAttribute("form", rejectForm.id);
              rejectButton.textContent = "Confirm Disapproval";
              rejectButton.setAttribute("aria-expanded", "true");
              requestAnimationFrame(() => rejectForm.querySelector("[data-inspect-preset-category]")?.focus());
            } else {
              confirmButton.type = "submit";
              confirmButton.setAttribute("form", confirmForm.id);
              confirmButton.disabled = confirmButton.dataset.confirmDisabled === "1";
              confirmButton.textContent = "Confirm & Endorse";
              rejectButton.type = "button";
              rejectButton.removeAttribute("form");
              rejectButton.textContent = "Disapprove / Reject";
              rejectButton.setAttribute("aria-expanded", "false");
              requestAnimationFrame(() => confirmForm.querySelector('select[name="ordinance_id"]')?.focus());
            }
          };
          rejectButton?.addEventListener("click", (event) => {
            if (rejectButton.dataset.mode === "reject") return;
            event.preventDefault();
            setRejectMode(true);
          });
          confirmButton?.addEventListener("click", (event) => {
            if (confirmButton.type === "button") {
              setRejectMode(false);
              return;
            }
            event.preventDefault();
            if (confirmForm?.reportValidity()) submitInspectForm(confirmForm, confirmButton);
          });
          previousButton?.addEventListener("click", () => navigateToAdjacent(-1));
          nextButton?.addEventListener("click", () => navigateToAdjacent(1));
          updateQueueNavigation();

          const form = rejectForm;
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
