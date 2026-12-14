{{-- A concern with no suggested ordinance: link one by hand, flag a new ordinance, or mark it unmatched. --}}
@extends('layouts.staff')
@section('title', 'Concern Details')
@section('heading', $concern->reference)
@section('lead', 'Review concern information, supporting evidence, ordinance matches, and decision history.')
@section('crumb', 'Concern detail')
@section('crumb-parent', 'Assigned Concerns')
@section('crumb-parent-url', route('staff.concerns.index'))
@section('back-url', route('staff.concerns.index'))
@section('back-label', 'Back to assigned concerns')

@section('content')
@php
    $isEnvironmentConcern = $concern->isEnvironmentRelated();
    $canSuggestNew = $canSuggestNew ?? (auth()->user()->isSbMember() || $canDecide);
    $decided = in_array($concern->decision, ['confirmed', 'rejected'], true);
@endphp
<div class="staff-concern-detail-layout">
  <div class="staff-concern-main-column">
    @include('staff.concerns.partials.detail-overview', [
        'concern' => $concern,
        'photoAvailable' => $photoAvailable,
    ])
    <div class="staff-concern-tabs" data-tabs data-initial="ordinances">
      <div class="tabs" role="tablist" aria-label="Concern review sections">
        <button type="button" data-tab="ordinances" role="tab" aria-controls="concern-ordinances" aria-selected="true">Ordinances</button>
        <button type="button" data-tab="decision" role="tab" aria-controls="concern-decision" aria-selected="false">Decision &amp; Activity Timeline</button>
      </div>
      <section class="card staff-detail-card" data-panel="ordinances" id="concern-ordinances" role="tabpanel">
        <h2>Ordinances</h2>
        <p class="staff-detail-no-match">No matching ordinances were found.</p>
      </section>
      <div data-panel="decision" id="concern-decision" role="tabpanel" hidden>
        <section class="card staff-detail-card">
          <h2>Concern decision</h2>
          @if($concern->reviewed_at)
            <div class="callout {{ in_array($concern->decision, ['unmatched', 'rejected'], true) ? 'red' : 'green' }} mt"><b>{{ $concern->decision === 'unmatched' ? 'Marked as unmatched' : ($concern->decision === 'rejected' ? 'Concern disapproved' : 'Ordinance linked manually') }}</b>
              {{ $concern->matchedOrdinance ? $concern->matchedOrdinance->title.' • ' : '' }}{{ $concern->reviewed_at->format('d M Y, h:i A') }}
              @if($concern->rejection_reason)<br><b>Reason:</b> {{ $concern->rejection_reason }}@endif
            </div>
          @endif
          @if($concern->suggest_new)
            <div class="callout mt"><b>Suggested for a new ordinance</b>This concern is flagged for the Sangguniang Bayan.</div>
          @endif

          @if($canSuggestNew && ! $decided && (! $isEnvironmentConcern || auth()->user()->isSbMember()))
            <form class="inline-form" method="POST" action="{{ route('staff.concerns.suggest', $concern) }}">@csrf<button class="btn primary" type="submit">Suggest new ordinance</button></form>
          @endif
          @if($canDecide && ! $decided)
            <div class="staff-detail-actions">
              <button class="btn {{ $isEnvironmentConcern ? 'primary' : 'outline' }}" type="button" data-open="link">{{ $isEnvironmentConcern ? 'Approve concern' : 'Manually link ordinance' }}</button>
              <button class="btn staff-detail-disapprove" type="button" data-open="{{ $isEnvironmentConcern ? 'disapproveConcern' : 'unmatchedConcern' }}">{{ $isEnvironmentConcern ? 'Disapprove concern' : 'Mark as unmatched' }}</button>
            </div>
          @elseif(! $canDecide)
            <p class="muted mt">SB Members may review concerns and draft legislative suggestions, but operational triage actions are reserved for MENRO Staff.</p>
          @else
            <p class="muted mt">This concern has already been reviewed.</p>
          @endif
        </section>
        <section class="card staff-detail-card staff-detail-timeline">
          <h2>Activity Timeline</h2>
          <div class="staff-activity-timeline">@include('partials.timeline', ['concern' => $concern])</div>
        </section>
      </div>
    </div>
  </div>
  @include('staff.concerns.partials.detail-evidence', ['concern' => $concern, 'photoAvailable' => $photoAvailable])
</div>
@endsection

@push('modals')
{{-- Manual link pop-up --}}
@if($canDecide)
  <div class="modal-back {{ $errors->hasAny(['ordinance_id', 'reason']) ? 'open' : '' }}" id="link" role="dialog" aria-modal="true" aria-labelledby="lTitle">
    <form class="modal" method="POST" action="{{ route('staff.concerns.link', $concern) }}">
      @csrf
      <div class="modal-head"><h2 id="lTitle">{{ $isEnvironmentConcern ? 'Approve concern' : 'Manually link ordinance' }}</h2><button type="button" data-close aria-label="Close">×</button></div>
      <p class="muted">Pick the ordinance that staff believe applies to this concern.</p>
      <label for="lOrd">Ordinance</label>
      <select class="form-select" id="lOrd" name="ordinance_id" required @disabled($ordinances->isEmpty())>
        <option value="">Select an active ordinance</option>
        @foreach($ordinances as $o)
          <option value="{{ $o->id }}" @selected(old('ordinance_id') == $o->id)>{{ $o->title }}</option>
        @endforeach
      </select>
      @if($ordinances->isEmpty())
        <p class="muted small" role="status">No active ordinances are available to apply to this concern.</p>
      @endif
      <label for="lWhy">Message (optional)</label>
      <textarea id="lWhy" name="reason" maxlength="500" placeholder="Add a message for the citizen.">{{ old('reason') }}</textarea>
      <div class="modal-actions">
        <button class="btn" type="button" data-close>Cancel</button>
        <button class="btn primary" type="submit" @disabled($ordinances->isEmpty())>{{ $isEnvironmentConcern ? 'Approve concern' : 'Link ordinance' }}</button>
      </div>
    </form>
  </div>

  @if($isEnvironmentConcern)
    @include('staff.concerns.partials.disapprove-modal', ['concern' => $concern])
  @else
  <div class="modal-back {{ $errors->has('rejection_reason') ? 'open' : '' }}" id="unmatchedConcern" role="dialog" aria-modal="true" aria-labelledby="unmatchedTitle">
      <form class="modal" method="POST" action="{{ route('staff.concerns.unmatched', $concern) }}">
        @csrf
        <div class="modal-head"><h2 id="unmatchedTitle">Mark as unmatched</h2><button type="button" data-close aria-label="Close">×</button></div>
        <label for="unmatchedReason">Reason *</label>
        <div class="quick-fill-presets" role="group" aria-label="Quick-fill presets">
          <button type="button" class="btn outline" data-unmatched-preset="This submission describes a routine operational service request rather than an environmental concern within the ordinance review process, so it should be referred to the appropriate municipal office.">Operational Service Request (No Violation)</button>
          <button type="button" class="btn outline" data-unmatched-preset="The issue described does not fall within MENRO's environmental mandate or the municipality's environmental enforcement authority, and should be directed to the agency or office responsible.">Outside MENRO Mandate</button>
        </div>
        <textarea id="unmatchedReason" name="rejection_reason" data-min-words="21" maxlength="1000" required placeholder="Explain your decision in at least 21 words.">{{ old('rejection_reason') }}</textarea>
        <div class="hint"><span id="unmatchedReasonCount">0</span> words · more than 20 required</div>
        @error('rejection_reason')<div class="error show">{{ $message }}</div>@enderror
        <div class="modal-actions">
          <button class="btn" type="button" data-close>Cancel</button>
          <button class="btn danger" type="submit">Mark as unmatched</button>
        </div>
      </form>
  </div>
  @endif
@endif
@endpush
@if($canDecide && ! $isEnvironmentConcern)
  @push('scripts')
    <script>
      const unmatchedReason=document.getElementById("unmatchedReason");
      const unmatchedReasonCount=document.getElementById("unmatchedReasonCount");
      if(unmatchedReason){
        const countWords=value=>(value.match(/[\p{L}\p{N}]+(?:['’][\p{L}\p{N}]+)*/gu)||[]).length;
        const update=()=>{
          const words=countWords(unmatchedReason.value);
          unmatchedReasonCount.textContent=words;
          unmatchedReason.setCustomValidity(words>20?"Please provide a reason with more than 20 words.":"");
        };
        unmatchedReason.addEventListener("input",update);update();
        document.querySelectorAll("[data-unmatched-preset]").forEach(button=>{
          button.addEventListener("click",()=>{
            unmatchedReason.value=button.dataset.unmatchedPreset;
            unmatchedReason.dispatchEvent(new Event("input",{bubbles:true}));
            unmatchedReason.focus();
          });
        });
      }
    </script>
  @endpush
@endif
