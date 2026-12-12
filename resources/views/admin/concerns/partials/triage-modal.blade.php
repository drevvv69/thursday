@php
    $currentStrikes = (int) $concern->current_strikes_count;
    $officeOptions = collect($concern->primaryReviewers())
        ->merge([
            'Municipal Engineering Office',
            'Municipal Health Office',
            'Municipal Disaster Risk Reduction and Management Office',
            'Barangay Captain of '.$concern->barangay,
        ])
        ->unique()
        ->values();
    $matches = $concern->matches->sortByDesc('score')->take(5);
@endphp
<div class="modal fade" id="triage-{{ $concern->id }}" tabindex="-1" aria-labelledby="triage-title-{{ $concern->id }}" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <div>
          <span class="text-secondary small">Ticket {{ $concern->reference }}</span>
          <h2 class="modal-title fs-5" id="triage-title-{{ $concern->id }}">{{ $concern->title ?: 'Concern report' }}</h2>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close inspector"></button>
      </div>
      <div class="modal-body">
        <div class="row g-4">
          <div class="col-lg-5">
            @if($concern->photo_path)
              <img class="triage-evidence" src="{{ route('admin.concerns.photo', $concern) }}" alt="Full photo evidence for {{ $concern->reference }}">
            @else
              <div class="triage-evidence-placeholder">No photo evidence attached</div>
            @endif
            <dl class="triage-facts">
              <div><dt>Submitted</dt><dd>{{ $concern->submitted_at?->timezone('Asia/Manila')->format('d M Y, h:i A') }} PHT</dd></div>
              <div><dt>Incident barangay</dt><dd>{{ $concern->incidentBarangay?->name ?: $concern->barangay }}</dd></div>
              <div><dt>Registered barangay</dt><dd>{{ $concern->registeredBarangay?->name ?: $concern->registered_barangay ?: 'Not recorded' }}</dd></div>
              <div><dt>Landmark</dt><dd>{{ $concern->location ?: 'Not provided' }}</dd></div>
              <div><dt>Citizen</dt><dd>{{ $concern->user?->name ?: 'Unknown' }} · {{ $currentStrikes }}/3 active strikes</dd></div>
              @if($concern->latitude !== null && $concern->longitude !== null)
                <div>
                  <dt>Map pin</dt>
                  <dd>
                    {{ number_format((float) $concern->latitude, 5) }}, {{ number_format((float) $concern->longitude, 5) }}
                    <a href="https://www.google.com/maps?q={{ $concern->latitude }},{{ $concern->longitude }}" target="_blank" rel="noopener noreferrer">Open map</a>
                  </dd>
                </div>
              @endif
            </dl>
          </div>
          <div class="col-lg-7">
            <h3 class="h6">Description</h3>
            <p class="triage-description">{{ $concern->description }}</p>
            <h3 class="h6 mt-4">Categories</h3>
            <p>@foreach($concern->categoryKeys() as $key)<span class="badge text-bg-light">{{ config('concerns.categories.'.$key.'.label', ucfirst($key)) }}</span> @endforeach</p>
            <h3 class="h6 mt-4">Top ordinance matches (Weighted Sum Model)</h3>
            @forelse($matches as $match)
              <div class="triage-match">
                <div class="d-flex justify-content-between gap-2">
                  <strong>{{ $match->ordinance?->number }} · {{ $match->ordinance?->title ?: 'Ordinance unavailable' }}</strong>
                  <span class="badge text-bg-primary">{{ $match->percent }}%</span>
                </div>
                <div class="progress mt-2" role="progressbar" aria-label="Ordinance match score" aria-valuenow="{{ $match->percent }}" aria-valuemin="0" aria-valuemax="100">
                  <div class="progress-bar" style="width: {{ $match->percent }}%"></div>
                </div>
              </div>
            @empty
              <p class="text-secondary">No ordinance suggestions are available yet.</p>
            @endforelse
          </div>
        </div>
      </div>
      @if(in_array($concern->triage_status, ['pending_review', 'in_progress'], true))
        <div class="modal-footer triage-decision-footer">
          <form method="POST" action="{{ route('admin.concerns.endorse', $concern) }}" class="triage-action-form">
            @csrf
            <label class="form-label" for="sla-{{ $concern->id }}">Resolution tier</label>
            <select class="form-select" id="sla-{{ $concern->id }}" name="sla_tier_days" required>
              <option value="3">Simple · 3 working days</option>
              <option value="7" selected>Complex · 7 working days</option>
              <option value="20">Highly technical · 20 working days</option>
            </select>
            <label class="form-label mt-2" for="office-{{ $concern->id }}">Refer to office</label>
            <select class="form-select" id="office-{{ $concern->id }}" name="assigned_to" required>
              @foreach($officeOptions as $office)<option value="{{ $office }}">{{ $office }}</option>@endforeach
            </select>
            <label class="form-label mt-2" for="ordinance-{{ $concern->id }}">Matched ordinance (optional)</label>
            <select class="form-select" id="ordinance-{{ $concern->id }}" name="matched_ordinance_id">
              <option value="">No ordinance match selected</option>
              @foreach($concern->matches->sortByDesc('score') as $match)
                @if($match->ordinance?->status === 'Active')
                  <option value="{{ $match->ordinance_id }}" @selected((int) $concern->matched_ordinance_id === (int) $match->ordinance_id)>
                    {{ $match->ordinance->number }} · {{ $match->ordinance->title }} ({{ $match->percent }}%)
                  </option>
                @endif
              @endforeach
              @if($concern->matchedOrdinance && !$concern->matches->contains('ordinance_id', $concern->matched_ordinance_id))
                <option value="{{ $concern->matched_ordinance_id }}" selected>{{ $concern->matchedOrdinance->number }} · {{ $concern->matchedOrdinance->title }}</option>
              @endif
            </select>
            <button type="submit" class="btn btn-success mt-3 w-100">Validate &amp; Endorse</button>
            <small class="form-text">Calculated from complete submission time, excluding weekends and configured Philippine holidays.</small>
          </form>

          <form method="POST" action="{{ route('admin.concerns.duplicate', $concern) }}" class="triage-action-form">
            @csrf
            <label class="form-label" for="master-{{ $concern->id }}">Link to active master ticket</label>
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
            <button type="submit" class="btn btn-outline-primary mt-3 w-100">Mark as Duplicate</button>
            <small class="form-text">Links without penalizing the citizen.</small>
          </form>

          <form method="POST" action="{{ route('admin.concerns.reject', $concern) }}" class="triage-action-form triage-action-form--reject">
            @csrf
            <label class="form-label" for="reject-{{ $concern->id }}">Nuisance / spam reason *</label>
            <textarea class="form-control" id="reject-{{ $concern->id }}" name="remarks" minlength="20" maxlength="2000" required placeholder="Explain why this report is nuisance or spam."></textarea>
            <button type="submit" class="btn btn-danger mt-3 w-100">Reject as Nuisance / Spam</button>
            <small class="form-text">Records one active strike. Three active strikes suspend the account.</small>
          </form>
        </div>
      @endif
      @if($concern->triage_status === 'in_progress')
        <form method="POST" action="{{ route('admin.concerns.resolve', $concern) }}" class="triage-resolution-form">
          @csrf
          <label class="form-label" for="resolve-{{ $concern->id }}">Resolution outcome *</label>
          <textarea class="form-control" id="resolve-{{ $concern->id }}" name="resolution_note" minlength="20" maxlength="2000" required placeholder="Summarize the action taken and result."></textarea>
          <button type="submit" class="btn btn-success mt-3">Mark ticket resolved</button>
        </form>
      @endif
    </div>
  </div>
</div>
