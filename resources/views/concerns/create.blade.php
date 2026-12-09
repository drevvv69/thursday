@extends('layouts.citizen')
@section('title', 'Submit a Concern')
@section('crumb', 'Submit a concern')
@section('crumb-parent', 'My concerns')
@section('crumb-parent-url', route('citizen.dashboard'))
@section('back-url', route('citizen.dashboard'))
@section('back-label', 'Back')

@section('content')
@php
    $v = fn ($key) => old($key, $draft[$key] ?? '');
    $cats = config('concerns.categories');
    $submissionAlert = match (true) {
        $permanentlyBlocked => [
            'title' => 'Account Suspended (Strike 3 of 3)',
            'message' => 'Your concern submission privileges are suspended pending review by an Administrator.',
            'class' => 'submission-alert--blocked',
        ],
        $accountSuspended => [
            'title' => 'Account suspended',
            'message' => 'Your account is suspended and cannot submit concerns. Contact an Administrator for assistance.',
            'class' => 'submission-alert--blocked',
        ],
        $submissionSuspendedUntil !== null => [
            'title' => '7-Day Cooldown (Strike 2 of 3)',
            'message' => 'You cannot submit concerns until '.$submissionSuspendedUntil->format('M j, Y').' at '.$submissionSuspendedUntil->format('g:i A').'. A 3rd strike will suspend your account.',
            'class' => 'submission-alert--suspension',
        ],
        $pendingConcernActive => [
            'title' => 'Concern awaiting review',
            'message' => 'You can submit another concern after your current concern has been reviewed.',
            'class' => 'submission-alert--suspension',
        ],
        default => null,
    };
@endphp
<h1>Submit a concern</h1>
<p class="lead">Report a local concern. Help the municipality connect community needs with the right ordinances. You can submit up to 3 concerns in any 24-hour period.</p>

<div class="grid concern-layout">
  <form class="card concern-form" id="form" method="POST" action="{{ route('concerns.preview') }}" enctype="multipart/form-data" novalidate>
    @csrf
    <div class="card-head"><h2>Submit a concern</h2><span class="pill">Step 1 of 2</span></div>
    <p class="sub">Tell us what happened. You can review everything before submitting.</p>

    @if($submissionAlert)
      <div class="submission-alert {{ $submissionAlert['class'] }}" role="alert">
        <svg class="submission-alert-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 3 2.8 19a1.2 1.2 0 0 0 1 1.8h16.4a1.2 1.2 0 0 0 1-1.8L12 3Z" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M12 9v4m0 3h.01" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
        <div>
          <strong>{{ $submissionAlert['title'] }}</strong>
          <p>{{ $submissionAlert['message'] }}</p>
        </div>
      </div>
    @elseif($cooldownEndsAt)
      <div class="callout amber" role="status"><b>Submission cooldown active.</b> You can submit again at {{ $cooldownEndsAt->format('h:i A') }}.</div>
    @elseif($remainingToday === 0)
      <div class="callout amber" role="status"><b>Daily limit reached.</b> You have {{ $remainingToday }} of 3 left today; try again after an earlier submission leaves the 24-hour window.</div>
    @else
      <div class="notice" role="status">You have {{ $remainingToday }} of 3 left today. Describe your concern in at least 20 characters.</div>
    @endif

    <div class="concern-form-grid">
      <fieldset class="concern-form-fields" @disabled($submissionLocked)>
      <div class="concern-form-column concern-form-left">
        <div class="concern-form-field">
          <label class="field" for="concernTitle">Concern title *</label>
          <input id="concernTitle" name="title" maxlength="120" value="{{ $v('title') }}" placeholder="E.g., Severe Street Flooding" required>
          <div class="hint">Use a short title that summarizes the issue.</div>
          @error('title')<div class="error show" role="alert">{{ $message }}</div>@enderror
        </div>
        <div class="concern-form-field concern-description-field">
          <label class="field" for="concern">Describe your concern *</label>
          <textarea id="concern" name="concern" minlength="20" maxlength="2000" required class="{{ $errors->has('concern') ? 'invalid' : '' }}" placeholder="What happened, where, and when?">{{ $v('concern') }}</textarea>
          <div class="hint">Reminder: Write in English only. Include what happened, where, and when (at least 20 characters).</div>
          <div class="counter"><span id="count">0</span> / 2000</div>
          @error('concern')<div class="error show">{{ $message }}</div>@enderror
        </div>

        <div class="concern-form-field categories-field">
          <div class="categories-header">
            <div class="field categories-title">Issue categories</div>
            <div class="add-wrap">
              <button type="button" class="btn-add" id="addBtn" aria-expanded="false" aria-controls="menu">+ Add category</button>
              <div class="menu" id="menu" role="group" aria-label="Available categories"></div>
            </div>
          </div>
          <div class="chips categories-chips" id="chips" aria-live="polite"></div>
          <div id="catInputs"></div>
          @error('categories.*')<div class="error show">{{ $message }}</div>@enderror
        </div>

        <div class="concern-form-field photo-field">
          <label class="field" for="photo">Photo *</label>
          <label class="photo {{ $errors->has('photo') ? 'invalid' : '' }}" for="photo">
            <span class="photo-icon">▣</span>
            <span><b>Choose a photo</b><small id="photoText">{{ !empty($draft['photo_name']) ? $draft['photo_name'].' • Selected (choose another to replace it)' : 'JPG or PNG • Up to 5 MB • No photo selected' }}</small></span>
            <input type="file" id="photo" name="photo" accept="image/jpeg,image/png">
          </label>
          <div class="photo-preview" id="photoPreview" {{ empty($draft['photo_path']) ? 'hidden' : '' }}>
            <img id="photoImage" src="{{ !empty($draft['photo_path']) ? route('concerns.draft-photo') : '' }}" alt="Selected concern photo">
          </div>
          @error('photo')<div class="error show">{{ $message }}</div>@enderror
          <div class="hint" id="photoScan" aria-live="polite"></div>
        </div>
      </div>
      <div class="concern-form-column concern-form-right">
        <section class="concern-location-card" aria-labelledby="locationMapTitle">
          <div class="location-map-heading">
            <h3 id="locationMapTitle">Pin Location on Map</h3>
            <button type="button" class="btn location-current-btn" id="useCurrentLocation">Use my current location</button>
          </div>
          <p class="hint">Your registered barangay: <strong>{{ $registeredBarangay ?: 'Not assigned' }}</strong>. It will be recorded with your concern.</p>
          @error('registered_barangay')<div class="error show" role="alert">{{ $message }}</div>@enderror
          <p class="hint location-map-message" id="locationMessage" aria-live="polite">Select a barangay to center the map and set a starting pin, then click or drag the pin to the exact location inside Victoria.</p>
          <div id="locationMap" class="location-map" role="application" aria-label="Map of Victoria. Place or drag the pin only inside the municipal boundary." data-barangay-coordinates='@json(config("concerns.barangay_coordinates"))' data-victoria-boundary='@json(config("concerns.victoria_boundary"))'></div>
          <input type="hidden" id="latitude" name="latitude" value="{{ $v('latitude') }}">
          <input type="hidden" id="longitude" name="longitude" value="{{ $v('longitude') }}">
          @error('latitude')<div class="error show" role="alert">{{ $message }}</div>@enderror
          <div class="concern-form-field barangay-field">
            <label class="field" for="barangay">Select Barangay *</label>
            <select id="barangay" name="barangay" class="{{ $errors->has('barangay') ? 'invalid' : '' }}" required>
              <option value="">Choose Barangay...</option>
              @foreach($barangays as $b)
                <option value="{{ $b }}" @selected($v('barangay') === $b)>{{ $b }}</option>
              @endforeach
            </select>
            @error('barangay')<div class="error show">{{ $message }}</div>@enderror
          </div>
          <div class="concern-form-field location-field">
            <label class="field" for="location">Specific Landmark / Address Details</label>
            <input type="text" id="location" name="location" maxlength="150" value="{{ $v('location') }}" placeholder="E.g., Near public market, in front of high school">
            <div class="hint">Pin the location, then add a nearby landmark if you know one. Do not enter a private home address.</div>
            @error('location')<div class="error show">{{ $message }}</div>@enderror
          </div>
        </section>
      </div>
      </fieldset>

      <div class="concern-form-bottom">
        <div class="actions">
          @if($submissionLocked)
            <button type="submit" class="btn primary" disabled>
              @if($submissionSuspendedUntil && ! $accountSuspended)
                Submissions Locked Until {{ $submissionSuspendedUntil->format('M j, Y') }}
              @elseif($permanentlyBlocked)
                Submissions Permanently Locked
              @elseif($pendingConcernActive)
                Submission Locked (Pending Review)
              @else
                Submissions Locked - Contact an Administrator
              @endif
            </button>
          @else
            <button type="submit" class="btn primary" {{ $submissionsBlocked ? 'disabled' : '' }}>Review concern &rarr;</button>
          @endif
          <button type="submit" class="btn" form="clear-form">Clear form</button>
        </div>
      </div>
    </div>
  </form>
  <form id="clear-form" method="POST" action="{{ route('concerns.clear') }}">@csrf @method('DELETE')</form>
</div>
@endsection

@push('head')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
@endpush

@push('scripts')
<script src="{{ asset('js/concern-map.js') }}"></script>
<script>
const CATS = @json($cats);
const $ = id => document.getElementById(id);
let selected = @json(array_values((array) old('categories', $draft['categories'] ?? [])))
  .filter(k => CATS[k] && CATS[k].selectable !== false);
const manuallySelected = new Set(selected);
const autoMatched = new Set();
let dismissed = new Set();

function detect(){
  const text = ($("concernTitle").value + " " + $("concern").value).toLowerCase();
  const matched = new Set(Object.entries(CATS)
    .filter(([,c])=>c.selectable !== false && (c.kw || []).some(w=>text.includes(w)))
    .map(([k])=>k));

  autoMatched.forEach(k=>{
    if(!matched.has(k)){
      autoMatched.delete(k);
      if(!manuallySelected.has(k)) selected = selected.filter(i=>i!==k);
    }
  });
  matched.forEach(k=>{
    if(!dismissed.has(k) && !manuallySelected.has(k) && !autoMatched.has(k)){
      autoMatched.add(k);
      selected.push(k);
    }
  });
}
function render(){
  $("chips").innerHTML = selected.length ? "" : '<span class="categories-empty">None selected</span>';
  $("catInputs").innerHTML = "";
  selected.forEach(k=>{
    const s = document.createElement("span"); s.className = "chip " + CATS[k].cls;
    s.textContent = CATS[k].label + " ";
    const x = document.createElement("button"); x.type = "button"; x.setAttribute("aria-label","Remove"); x.textContent = "×";
    x.onclick = ()=>{
      selected = selected.filter(i=>i!==k);
      manuallySelected.delete(k);
      autoMatched.delete(k);
      dismissed.add(k);
      render();
    };
    s.appendChild(x); $("chips").appendChild(s);

    const h = document.createElement("input"); h.type = "hidden"; h.name = "categories[]"; h.value = k;
    $("catInputs").appendChild(h);
  });
  $("menu").innerHTML = "";
  Object.entries(CATS).filter(([k,c])=>c.selectable !== false && !selected.includes(k)).forEach(([k,c])=>{
    const b = document.createElement("button"); b.type = "button"; b.textContent = c.label;
    b.onclick = ()=>{
      selected.push(k);
      manuallySelected.add(k);
      dismissed.delete(k);
      closeMenu();
      render();
    };
    $("menu").appendChild(b);
  });
}
function closeMenu(){
  $("menu").classList.remove("open");
  $("addBtn").setAttribute("aria-expanded","false");
}
$("addBtn").onclick = e=>{
  e.stopPropagation();
  const open = !$("menu").classList.contains("open");
  $("menu").classList.toggle("open", open);
  $("addBtn").setAttribute("aria-expanded", String(open));
};
document.addEventListener("click", closeMenu);

let detectTimer;
function scheduleDetection(){
  clearTimeout(detectTimer);
  detectTimer = setTimeout(()=>{ detect(); render(); }, 250);
}
$("concern").addEventListener("input", ()=>{
  const length=$("concern").value.length;
  $("count").textContent = length;
  $("count").style.color = length >= 20 ? "#15803D" : "#B45309";
  if(length>=1800&&length<2000) window.UI?.announce("Concern text is at 90 percent of the character limit.");
  if(length>=2000) window.UI?.announce("Concern text has reached 2,000 characters.");
  scheduleDetection();
});
$("concernTitle").addEventListener("input", scheduleDetection);
$("photo").addEventListener("change", e=>{
  const f = e.target.files[0];
  if(f){
    const scan=$("photoScan");
    scan.textContent="Scanning for viruses...";
    const reader=new FileReader();
    reader.onload=()=>{
      const bytes=new Uint8Array(reader.result);
      const isJpeg=bytes[0]===255&&bytes[1]===216&&bytes[2]===255;
      const isPng=bytes[0]===137&&bytes[1]===80&&bytes[2]===78&&bytes[3]===71;
      if(/\.[^./]+\.[^./]+$/i.test(f.name)){scan.textContent="Blocked: double file extensions are not allowed.";e.target.value="";return;}
      if(!isJpeg&&!isPng){scan.textContent="Blocked: file signature does not match JPG or PNG.";e.target.value="";return;}
      let asText="";
      for(let i=0;i<Math.min(bytes.length,4096);i++)asText+=String.fromCharCode(bytes[i]);
      if(asText.toLowerCase().includes("eicar")){scan.textContent="Blocked: infected test file detected (EICAR).";e.target.value="";return;}
      setTimeout(()=>scan.textContent="Clean. This is a simulated virus scan.",650);
    };
    reader.readAsArrayBuffer(f);
  }

  const preview = $("photoPreview");
  const image = $("photoImage");
  if(f && f.size > 5*1024*1024){ alert("Photo must be 5 MB or smaller."); e.target.value = ""; return; }
  if(f && !["image/jpeg","image/png"].includes(f.type)){ alert("Please upload a JPG or PNG photo."); e.target.value = ""; return; }
  $("photoText").textContent = f ? f.name + " • " + (f.size/1048576).toFixed(1) + " MB" : "JPG or PNG • Up to 5 MB • No photo selected";
  if(f){
    if(image.dataset.previewUrl) URL.revokeObjectURL(image.dataset.previewUrl);
    const url = URL.createObjectURL(f);
    image.dataset.previewUrl = url;
    image.src = url;
    preview.hidden = false;
  }
});
$("count").textContent = $("concern").value.length;
$("count").style.color = $("concern").value.length >= 20 ? "#15803D" : "#B45309";
render();
</script>

@endpush
