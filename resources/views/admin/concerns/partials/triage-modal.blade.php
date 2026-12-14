@php
    $currentStrikes = (int) $concern->current_strikes_count;
    $officeOptions = [
        'MENRO',
        'SB Committee on Environment',
        'Barangay Captain of '.$concern->barangay,
    ];
    $matches = $concern->matches
        ->sortByDesc('score')
        ->filter(fn ($match) => $match->ordinance?->isMatchingEligible())
        ->take(5);
    $topMatch = $matches->first();
    $selectedOrdinanceId = $concern->matchedOrdinance?->isMatchingEligible()
        ? (int) $concern->matched_ordinance_id
        : (int) ($topMatch?->ordinance_id ?? 0);
    $categoryLabels = collect($concern->categoryKeys())
        ->map(fn ($key) => config('concerns.categories.'.$key.'.label', ucfirst($key)))
        ->all();
@endphp
<div class="modal fade triage-inspect-modal" id="triage-{{ $concern->id }}" tabindex="-1" aria-labelledby="triage-title-{{ $concern->id }}" aria-hidden="true">
  <div class="modal-dialog modal-dialog-scrollable triage-inspect-dialog">
    <div class="modal-content">
      <div class="modal-header triage-inspect-header">
        <div class="triage-inspect-heading">
          <span class="text-secondary small">Ticket {{ $concern->reference }}</span>
          <h2 class="modal-title fs-5" id="triage-title-{{ $concern->id }}">{{ $concern->title ?: 'Concern report' }}</h2>
        </div>
        <div class="triage-modal-nav">
          <button type="button" class="btn btn-sm triage-modal-nav-button" data-triage-modal-nav="previous" aria-label="Previous ticket">← Previous</button>
          <button type="button" class="btn btn-sm triage-modal-nav-button" data-triage-modal-nav="next" aria-label="Next ticket">Next →</button>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close inspector"></button>
        </div>
      </div>

      <div class="modal-body triage-inspect-grid">
        <section class="triage-evidence-column" aria-label="Complete report evidence">
          @if($concern->photo_path)
            <button type="button" class="triage-evidence-button" data-triage-photo-url="{{ route('admin.concerns.photo', $concern) }}" aria-label="Open full-size evidence photo">
              <img class="triage-evidence" src="{{ route('admin.concerns.photo', $concern) }}" alt="Photo evidence for {{ $concern->reference }}">
            </button>
          @else
            <div class="triage-evidence-placeholder">No photo evidence attached</div>
          @endif

          <h3 class="h6 triage-inspect-section-title">Description</h3>
          <p class="triage-description">{{ $concern->description ?: 'No description provided.' }}</p>
          <div class="triage-category-pills">
            @forelse($categoryLabels as $category)
              <span class="badge text-bg-light">{{ $category }}</span>
            @empty
              <span class="badge text-bg-light">Uncategorized</span>
            @endforelse
          </div>

          @if($topMatch)
            <div class="triage-top-match">
              <span>Top WSM Ordinance Match</span>
              <strong>{{ $topMatch->ordinance->displayLabel() }} · {{ $topMatch->percent }}% · {{ ucfirst($topMatch->confidence) }} confidence</strong>
            </div>
          @else
            <div class="triage-top-match triage-top-match--pending">
              <span>Top WSM Ordinance Match</span>
              <strong>{{ $concern->analyzed_at ? 'No qualifying WSM match' : 'Pending WSM match' }}</strong>
            </div>
          @endif

          <dl class="triage-facts triage-facts-grid">
            <div><dt>Submitted</dt><dd>{{ $concern->submitted_at?->timezone('Asia/Manila')->format('d M Y, h:i A') }} PHT</dd></div>
            <div><dt>Incident barangay</dt><dd>{{ $concern->incidentBarangay?->name ?: $concern->barangay }}</dd></div>
            <div><dt>Registered barangay</dt><dd>{{ $concern->registeredBarangay?->name ?: $concern->registered_barangay ?: 'Not recorded' }}</dd></div>
            <div><dt>Citizen &amp; strikes</dt><dd>{{ $concern->user?->name ?: 'Unknown' }} · {{ $currentStrikes }}/3 active strikes</dd></div>
            <div class="triage-fact-map">
              <dt>Landmark &amp; map pin</dt>
              <dd>
                {{ $concern->location ?: 'Not provided' }}
                @if($concern->latitude !== null && $concern->longitude !== null)
                  <br><span>{{ number_format((float) $concern->latitude, 5) }}, {{ number_format((float) $concern->longitude, 5) }}</span>
                  <a href="https://www.google.com/maps?q={{ $concern->latitude }},{{ $concern->longitude }}" target="_blank" rel="noopener noreferrer">Open map</a>
                @endif
              </dd>
            </div>
          </dl>
        </section>

        <aside class="triage-decision-column" aria-label="Ticket decision panel">
          @if(in_array($concern->triage_status, ['pending_review', 'in_progress'], true))
            <div class="triage-decision-tabs" role="tablist" aria-label="Ticket decision workflow">
              <button type="button" role="tab" aria-selected="true" data-triage-decision-tab="endorse">Validate &amp; Endorse</button>
              <button type="button" role="tab" aria-selected="false" data-triage-decision-tab="duplicate">Mark Duplicate</button>
              <button type="button" role="tab" aria-selected="false" data-triage-decision-tab="reject">Reject / Strike</button>
            </div>

            <section class="triage-decision-panel" data-triage-decision-panel="endorse">
              <form method="POST" action="{{ route('admin.concerns.endorse', $concern) }}" class="triage-action-form">
                @csrf
                <label class="form-label" for="sla-{{ $concern->id }}">Resolution tier *</label>
                <select class="form-select" id="sla-{{ $concern->id }}" name="sla_tier_days" required>
                  <option value="3">Simple · 3 working days</option>
                  <option value="7" selected>Complex · 7 working days</option>
                  <option value="20">Highly technical · 20 working days</option>
                </select>
                <label class="form-label" for="office-{{ $concern->id }}">Refer to office *</label>
                <select class="form-select" id="office-{{ $concern->id }}" name="assigned_to" required>
                  @foreach($officeOptions as $office)<option value="{{ $office }}">{{ $office }}</option>@endforeach
                </select>
                <label class="form-label" for="ordinance-{{ $concern->id }}">Matched ordinance</label>
                <select class="form-select" id="ordinance-{{ $concern->id }}" name="matched_ordinance_id">
                  <option value="">No ordinance match selected</option>
                  @foreach($matches as $match)
                    <option value="{{ $match->ordinance_id }}" @selected($selectedOrdinanceId === (int) $match->ordinance_id)>
                      {{ $match->ordinance->displayLabel() }} ({{ $match->percent }}%)
                    </option>
                  @endforeach
                </select>
                <button type="submit" class="btn triage-primary-button w-100">Validate &amp; Endorse</button>
              </form>
            </section>

            <section class="triage-decision-panel" data-triage-decision-panel="duplicate" hidden>
              <form method="POST" action="{{ route('admin.concerns.duplicate', $concern) }}" class="triage-action-form">
                @csrf
                <label class="form-label" for="master-{{ $concern->id }}">Link to active master ticket *</label>
                <select class="form-select triage-master-select" id="master-{{ $concern->id }}" name="master_ticket_id" required
                        data-incident-barangay="{{ $concern->incident_barangay_id }}"
                        data-categories='@json($concern->categories ?? [])'
                        data-ordinance="{{ $concern->bestOrdinanceId() }}">
                  <option value="">Choose matching ticket</option>
                  @foreach($possibleMasters as $master)
                    @if($master->id !== $concern->id)
                      <option value="{{ $master->id }}"
                              data-incident-barangay="{{ $master->incident_barangay_id }}"
                              data-categories='@json($master->categories ?? [])'
                              data-ordinance="{{ $master->bestOrdinanceId() }}">
                        {{ $master->reference }} · {{ $master->title ?: 'Concern report' }} · {{ $master->barangay }}
                      </option>
                    @endif
                  @endforeach
                </select>
                <button type="submit" class="btn triage-secondary-button w-100">Mark as Duplicate</button>
                <small class="form-text">Links without penalizing the citizen.</small>
              </form>
            </section>

            <section class="triage-decision-panel" data-triage-decision-panel="reject" hidden>
              <form method="POST" action="{{ route('admin.concerns.reject', $concern) }}" class="triage-action-form triage-action-form--reject">
                @csrf
                <label class="form-label" for="reject-{{ $concern->id }}">Nuisance / spam reason *</label>
                <div class="d-flex flex-wrap gap-2 mb-2" role="group" aria-label="Quick-fill presets">
                  <button type="button" class="btn btn-sm btn-outline-secondary" data-triage-reject-preset="Duplicate submission of an already active report for the same location and incident.">Duplicate Report</button>
                  <button type="button" class="btn btn-sm btn-outline-secondary" data-triage-reject-preset="Submitted photo or location details are too blurry or incomplete to verify the concern.">Incomplete / Blurry Evidence</button>
                  <button type="button" class="btn btn-sm btn-outline-secondary" data-triage-reject-preset="Reported concern falls outside the jurisdiction and environmental mandate of MENRO Victoria.">Outside Jurisdiction</button>
                  <button type="button" class="btn btn-sm btn-outline-secondary" data-triage-reject-preset="Verified false, nuisance, or spam submission violating community reporting guidelines.">Nuisance / Spam Report</button>
                </div>
                <textarea class="form-control" id="reject-{{ $concern->id }}" name="remarks" minlength="20" maxlength="2000" required placeholder="Explain why this report is nuisance or spam."></textarea>
                <button type="submit" class="btn triage-danger-button w-100">Reject as Nuisance / Spam</button>
                <small class="form-text">Records 1 active strike; 3 strikes suspend the account.</small>
              </form>
            </section>

            @if($concern->triage_status === 'in_progress')
              <form method="POST" action="{{ route('admin.concerns.resolve', $concern) }}" class="triage-resolution-form">
                @csrf
                <label class="form-label" for="resolve-{{ $concern->id }}">Resolution outcome *</label>
                <textarea class="form-control" id="resolve-{{ $concern->id }}" name="resolution_note" minlength="20" maxlength="2000" required placeholder="Summarize the action taken and result."></textarea>
                <button type="submit" class="btn triage-primary-button w-100">Save Resolution</button>
              </form>
            @endif
          @else
            <div class="triage-decision-closed">
              <strong>Ticket is no longer open for triage.</strong>
              <span>Current status: {{ str_replace('_', ' ', ucfirst($concern->triage_status)) }}</span>
            </div>
          @endif
        </aside>
      </div>
    </div>
  </div>
</div>
