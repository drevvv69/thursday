@extends('layouts.citizen')
@section('title', 'Review Your Concern')
@section('crumb', 'Review your concern')
@section('crumb-parent', 'Submit a concern')
@section('crumb-parent-url', route('concerns.create'))
@section('back-url', route('concerns.create'))
@section('back-label', 'Back to edit')

@push('head')
<link rel="stylesheet" href="{{ asset('css/concern-workflow.css') }}">
@endpush

@section('content')
@php $cats = config('concerns.categories'); $keys = $draft['categories'] ?: ['other']; @endphp
<h1>Review your concern</h1>
<p class="lead">Check this read-only summary. You may go back to edit before confirming; after submission, the ticket is locked from citizen edits.</p>
<ol class="concern-workflow-steps" aria-label="Concern reporting steps">
  <li><span>1</span> Details &amp; Photo</li>
  <li aria-current="step"><span>2</span> Review &amp; Confirm</li>
  <li><span>3</span> Tracking Ticket</li>
</ol>

<div class="grid review-layout">
  <section class="card review-report">
    <div class="card-head review-report-header">
      <h2>Your report</h2>
      <a class="btn review-edit-btn" href="{{ route('concerns.create') }}">Edit details</a>
    </div>
    <div class="review-report-body">
      <div class="review-report-details">
        <div class="sub review-original-label">Concern title</div>
        <h3 class="review-concern-title">{{ $draft['title'] ?? 'Concern report' }}</h3>
        <div class="sub review-original-label">Description</div>
        <div class="quote">{{ $draft['concern'] }}</div>

        <div class="review-report-meta">
          <div class="kv"><div class="k">Incident barangay</div><div class="v">{{ $draft['barangay'] }}</div></div>
          <div class="kv"><div class="k">Registered barangay</div><div class="v">{{ $draft['registered_barangay'] ?? 'Not recorded' }}</div></div>
          <div class="kv"><div class="k">Public landmark</div><div class="v">{{ $draft['location'] ?: 'Not provided' }}</div></div>
          <div class="kv"><div class="k">Map pin</div><div class="v">{{ isset($draft['latitude'], $draft['longitude']) ? number_format((float) $draft['latitude'], 5).', '.number_format((float) $draft['longitude'], 5) : 'Not provided' }}</div></div>
        </div>
        <div class="kv">
          <div class="k">Categories • One concern, multiple categories</div>
          <div class="chips review-category-chips">
            @foreach($keys as $k)<span class="chip {{ $cats[$k]['cls'] }}">{{ $cats[$k]['label'] }}</span>@endforeach
          </div>
        </div>
      </div>
      <div class="review-photo-field">
        <div class="k">Attached photo</div>
        @if(!empty($draft['photo_path']))
          <div class="review-photo">
            <img src="{{ route('concerns.draft-photo') }}" alt="Photo attached to this concern">
          </div>
          <div class="v photo-name">{{ $draft['photo_name'] }}</div>
        @else
          <div class="v">No photo attached</div>
        @endif
      </div>
    </div>
  </section>

  <aside>
    <form class="card" method="POST" action="{{ route('concerns.store') }}">
      @csrf
      <h2>Before you send</h2>
      <p class="sub review-before-copy">This report will be recorded for municipal analysis and ordinance matching. Authorized staff will review the match before taking any next step.</p>
      <div class="notice review-reference-notice">Keep your reference number after submission. Your report is not yet submitted.</div>
      @error('eligibility')<div class="error show" role="alert">{{ $message }}</div>@enderror
      @error('duplicate')<div class="error show" role="alert">{{ $message }}</div>@enderror
      @error('rate_limit')<div class="error show" role="alert">{{ $message }}</div>@enderror
      @if($cooldownSeconds > 0 || $errors->has('rate_limit'))
        <div class="notice" id="reviewCooldownBanner" role="status" data-cooldown-seconds="{{ $cooldownSeconds }}">
          {{ $rateLimitMessage ?: $errors->first('rate_limit') }}
          <span>Next submission available in <strong id="reviewCooldownTimer">00:00</strong>.</span>
        </div>
      @endif
      <label class="check"><input type="checkbox" id="agree" name="agree" value="1" required> <span>I have checked these details and understand they will be shared with authorized municipal staff.</span></label>
      @error('agree')<div class="error show">{{ $message }}</div>@enderror
      <button class="btn primary block" id="submit" type="submit" {{ $cooldownSeconds > 0 ? 'disabled' : '' }}>Submit concern</button>
    </form>
    <p class="fine">Only include the information needed to understand your concern. Do not submit passwords, identity numbers or private medical records.</p>
  </aside>
</div>
@endsection

@push('scripts')
<script>
const agree = document.getElementById("agree"), submit = document.getElementById("submit");
let cooldownSeconds = Number(document.getElementById("reviewCooldownBanner")?.dataset.cooldownSeconds || 0);
const updateSubmitState = () => submit.disabled = !agree.checked || cooldownSeconds > 0;
agree.onchange = updateSubmitState;
const updateCooldown = () => {
  const timer = document.getElementById("reviewCooldownTimer");
  if(!timer) return;
  timer.textContent = String(Math.floor(cooldownSeconds / 60)).padStart(2, "0") + ":" + String(cooldownSeconds % 60).padStart(2, "0");
};
updateCooldown();
updateSubmitState();
if(cooldownSeconds > 0){
  const cooldownInterval = setInterval(() => {
    cooldownSeconds = Math.max(0, cooldownSeconds - 1);
    updateCooldown();
    updateSubmitState();
    if(cooldownSeconds <= 0) clearInterval(cooldownInterval);
  }, 1000);
}
</script>
@endpush
