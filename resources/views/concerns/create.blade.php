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
        default => null,
    };
@endphp
<h1>Submit a concern</h1>
<p class="lead">Report a local concern. Help the municipality connect community needs with the right ordinances. Distinct, complete reports are welcome; duplicate reports are linked to an active ticket.</p>

<ol class="concern-workflow-steps" aria-label="Concern reporting steps">
  <li aria-current="step"><span>1</span> Details &amp; Photo</li>
  <li><span>2</span> Review &amp; Confirm</li>
  <li><span>3</span> Tracking Ticket</li>
</ol>

<div class="grid concern-layout">
  <form class="card concern-form" id="form" method="POST" action="{{ route('concerns.preview') }}" enctype="multipart/form-data" novalidate
        data-duplicate-check-url="{{ route('concerns.duplicate-check') }}"
        data-review-url="{{ route('concerns.review') }}"
        data-store-url="{{ route('concerns.store') }}"
        data-has-existing-photo="{{ !empty($draft['photo_path']) ? 'true' : 'false' }}">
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
    @else
      <div class="notice" role="status">Describe what happened, where, and when. Write in the language you are comfortable with; English guidance can help ordinance matching.</div>
    @endif
    @error('eligibility')<div class="error show" role="alert">{{ $message }}</div>@enderror
    @error('account_status')<div class="error show" role="alert">{{ $message }}</div>@enderror
    @error('duplicate')<div class="error show" role="alert">{{ $message }}</div>@enderror
    @error('rate_limit')<div class="error show" role="alert">{{ $message }}</div>@enderror
    @if($cooldownSeconds > 0 || $errors->has('rate_limit'))
      <div class="notice" id="cooldownBanner" role="status" data-cooldown-seconds="{{ $cooldownSeconds }}">
        {{ $rateLimitMessage ?: $errors->first('rate_limit') }}
        <span>Next submission available in <strong id="cooldownTimer">00:00</strong>.</span>
      </div>
    @endif
    <div id="duplicateAlerts" class="concern-duplicate-alerts" aria-live="polite"></div>

    <div class="concern-form-grid">
      <fieldset class="concern-form-fields" @disabled($submissionLocked)>
      <div class="concern-form-column concern-form-left">
        <div class="concern-form-field">
          <label class="field" for="concernTitle">Concern title *</label>
          <input id="concernTitle" name="title" maxlength="120" value="{{ $v('title') }}" placeholder="E.g., Severe Street Flooding" required>
          <div class="hint">Use a short title that summarizes the issue. <span id="titleCount">{{ mb_strlen((string) $v('title')) }}</span>/120</div>
          @error('title')<div class="error show" role="alert">{{ $message }}</div>@enderror
        </div>
        <div class="concern-form-field concern-description-field">
          <label class="field" for="concern">Describe your concern *</label>
          <textarea id="concern" name="concern" minlength="20" maxlength="2000" required class="{{ $errors->has('concern') ? 'invalid' : '' }}" placeholder="What happened? Where did it happen? When did you notice it?">{{ $v('concern') }}</textarea>
          <div class="hint">English, Filipino, or Taglish are accepted. English may help ordinance matching. Include what happened, where, and when.</div>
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
            <input type="file" id="photo" name="photo" accept="image/jpeg,image/png" @required(empty($draft['photo_path']))>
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
            <select id="barangay" name="incident_barangay_id" class="form-select {{ $errors->has('incident_barangay_id') ? 'invalid' : '' }}" required>
              <option value="">Choose Barangay...</option>
              @foreach($barangays as $b)
                <option value="{{ $b->id }}" data-name="{{ $b->name }}" @selected((string) $v('incident_barangay_id') === (string) $b->id)>{{ $b->name }}</option>
              @endforeach
            </select>
            @error('incident_barangay_id')<div class="error show">{{ $message }}</div>@enderror
          </div>
          <div class="concern-form-field location-field">
            <label class="field" for="location">Specific Landmark / Address Details</label>
            <input type="text" id="location" name="location" maxlength="150" value="{{ $v('location') }}" placeholder="E.g., Near public market, in front of high school">
            <div class="hint">A map pin is optional. Add a public landmark if useful; do not enter a private home address.</div>
            @error('location')<div class="error show">{{ $message }}</div>@enderror
          </div>
        </section>
      </div>
      </fieldset>

      <div class="concern-form-bottom">
        <div class="actions">
          @if($submissionLocked)
            <button type="submit" class="btn primary" disabled>
              @if($permanentlyBlocked)
                Submissions Permanently Locked
              @else
                Submissions Locked - Contact an Administrator
              @endif
            </button>
          @else
            <button id="submitConcernButton" type="submit" class="btn primary" {{ $submissionsBlocked || $cooldownSeconds > 0 ? 'disabled' : '' }}>Review concern &rarr;</button>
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
<link rel="stylesheet" href="{{ asset('css/concern-workflow.css') }}">
@endpush

@push('scripts')
<script src="{{ asset('js/concern-map.js') }}"></script>
<script>
const CATS = @json($cats);
const $ = id => document.getElementById(id);
const form = $("form");
let selected = @json(array_values((array) old('categories', $draft['categories'] ?? [])))
  .filter(k => CATS[k] && CATS[k].selectable !== false);
const manuallySelected = new Set(selected);
const autoMatched = new Set();
let dismissed = new Set();
let duplicateTimer;
let duplicateCheckSequence = 0;
let exactDuplicateUrl = null;

function detect(){
  // Hick's Law: suggest a small set of relevant categories while keeping server language-agnostic.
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
      scheduleDuplicateCheck();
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
      scheduleDuplicateCheck();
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
  detectTimer = setTimeout(()=>{ detect(); render(); scheduleDuplicateCheck(); }, 250);
}
$("concern").addEventListener("input", ()=>{
  $("concern").setCustomValidity("");
  const length=$("concern").value.length;
  $("count").textContent = length;
  $("count").style.color = length >= 20 ? "#15803D" : "#B45309";
  if(length>=1800&&length<2000) window.UI?.announce("Concern text is at 90 percent of the character limit.");
  if(length>=2000) window.UI?.announce("Concern text has reached 2,000 characters.");
  scheduleDetection();
  scheduleDuplicateCheck();
});
$("concernTitle").addEventListener("input", ()=>{
  $("concernTitle").setCustomValidity("");
  $("titleCount").textContent = $("concernTitle").value.length;
  scheduleDetection();
  scheduleDuplicateCheck();
});
$("barangay").addEventListener("change", ()=>{
  $("barangay").setCustomValidity("");
  scheduleDuplicateCheck();
});
$("photo").addEventListener("change", e=>{
  e.target.setCustomValidity("");
  const f = e.target.files[0];
  if(f){
    if(f.size > 5*1024*1024){ alert("Photo must be 5 MB or smaller."); e.target.value = ""; return; }
    if(!["image/jpeg","image/png"].includes(f.type)){ alert("Please upload a JPG or PNG photo."); e.target.value = ""; return; }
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
  $("photoText").textContent = f ? f.name + " • " + (f.size/1048576).toFixed(1) + " MB" : "JPG or PNG • Up to 5 MB • No photo selected";
  if(f){
    if(image.dataset.previewUrl) URL.revokeObjectURL(image.dataset.previewUrl);
    const url = URL.createObjectURL(f);
    image.dataset.previewUrl = url;
    image.src = url;
    preview.hidden = false;
  }
});

function scheduleDuplicateCheck(){
  clearTimeout(duplicateTimer);
  const sequence = ++duplicateCheckSequence;
  exactDuplicateUrl = null;
  duplicateTimer = setTimeout(async ()=>{
    const title = $("concernTitle").value.trim();
    const concern = $("concern").value.trim();
    const barangayId = $("barangay").value;
    const alerts = $("duplicateAlerts");
    alerts.replaceChildren();
    if(!title || concern.length < 20 || !barangayId) return;

    try {
      const response = await fetch(form.dataset.duplicateCheckUrl, {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
          "Accept": "application/json",
          "X-CSRF-TOKEN": form.querySelector('input[name="_token"]').value
        },
        body: JSON.stringify({
          title,
          concern,
          incident_barangay_id: barangayId,
          categories: selected,
          latitude: $("latitude").value || null,
          longitude: $("longitude").value || null
        })
      });
      if(sequence !== duplicateCheckSequence) return;
      if(!response.ok) return;
      const result = await response.json();
      if(sequence !== duplicateCheckSequence) return;
      if(result.exact_self_duplicate){
        exactDuplicateUrl = result.exact_self_duplicate.url;
        const message = document.createElement("p");
        message.textContent = "You already submitted this exact concern. Track the existing ticket: ";
        const link = document.createElement("a");
        link.href = exactDuplicateUrl;
        link.textContent = result.exact_self_duplicate.reference;
        message.appendChild(link);
        alerts.appendChild(message);
      } else if(result.matches?.length){
        const message = document.createElement("p");
        message.textContent = "Similar active reports were found. Expand a ticket to review its safe summary, or link your report directly.";
        alerts.appendChild(message);
        result.matches.forEach((match) => {
          const card = document.createElement("div");
          card.className = "status-box concern-duplicate-match";

          const details = document.createElement("details");
          const summary = document.createElement("summary");
          summary.textContent = `${match.reference} · ${match.primary_category || "Concern report"}`;
          details.appendChild(summary);

          const facts = document.createElement("dl");
          const addFact = (label, value) => {
            const term = document.createElement("dt");
            term.textContent = label;
            const description = document.createElement("dd");
            description.textContent = value;
            facts.append(term, description);
          };
          const status = document.createElement("span");
          status.className = "pill";
          status.textContent = match.status;
          const statusTerm = document.createElement("dt");
          statusTerm.textContent = "Status";
          const statusDescription = document.createElement("dd");
          statusDescription.appendChild(status);
          facts.append(statusTerm, statusDescription);
          addFact("Date reported", match.reported_date || "Date unavailable");
          addFact("General landmark / location", match.location || "Not specified");
          addFact("Linked citizen reports", String(match.linked_report_count || 0));
          details.appendChild(facts);
          card.appendChild(details);

          const linkButton = document.createElement("button");
          linkButton.type = "button";
          linkButton.className = "btn primary";
          linkButton.textContent = "Link to this Master Ticket";
          linkButton.addEventListener("click", () => linkExistingMaster(match.reference, linkButton, card));
          card.appendChild(linkButton);
          alerts.appendChild(card);
        });
      }
    } catch (error) {
      if(sequence !== duplicateCheckSequence) return;
      const notice = document.createElement("p");
      notice.textContent = "Live duplicate checking is unavailable. The server will still check for duplicates before submission.";
      alerts.replaceChildren(notice);
    }
  }, 250);
}

async function linkExistingMaster(reference, button, card){
  const originalLabel = button.textContent;
  button.disabled = true;
  button.textContent = "Linking...";
  card.querySelector('[role="alert"]')?.remove();

  try {
    const previewResponse = await fetch(form.action, {
      method: "POST",
      body: new FormData(form),
      headers: { "Accept": "text/html" },
      credentials: "same-origin"
    });
    const reviewPath = new URL(form.dataset.reviewUrl, window.location.href).pathname;
    if(!previewResponse.redirected){
      throw new Error("The concern could not be validated. Please try again.");
    }
    if(new URL(previewResponse.url, window.location.href).pathname !== reviewPath){
      window.location.assign(previewResponse.url);
      return;
    }

    const linkData = new FormData();
    const csrfToken = form.querySelector('input[name="_token"]')?.value;
    if(!csrfToken) throw new Error("The security token is missing. Refresh the page and try again.");
    linkData.set("_token", csrfToken);
    linkData.set("agree", "1");
    linkData.set("duplicate_confirmed", "1");
    linkData.set("duplicate_concern_reference", reference);

    const linkResponse = await fetch(form.dataset.storeUrl, {
      method: "POST",
      body: linkData,
      headers: { "Accept": "text/html" },
      credentials: "same-origin"
    });
    if(!linkResponse.redirected){
      throw new Error("The report could not be linked. Please try again.");
    }
    window.location.assign(linkResponse.url);
  } catch (error) {
    button.disabled = false;
    button.textContent = originalLabel;
    const message = document.createElement("p");
    message.className = "error show";
    message.setAttribute("role", "alert");
    message.textContent = error.message || "The report could not be linked. Please try again.";
    card.appendChild(message);
  }
}

form.addEventListener("submit", event=>{
  // Postel's Law: enforce completeness and file rules here, never a particular written language.
  const title = $("concernTitle");
  const concern = $("concern");
  const photo = $("photo");
  const hasPhoto = form.dataset.hasExistingPhoto === "true" || photo.files.length > 0;
  if(exactDuplicateUrl){
    event.preventDefault();
    $("duplicateAlerts").scrollIntoView({behavior:"smooth", block:"center"});
    return;
  }
  if(!title.value.trim() || concern.value.trim().length < 20 || !$("barangay").value || !hasPhoto){
    event.preventDefault();
    if(!title.value.trim()) title.setCustomValidity("Enter a concern title.");
    else title.setCustomValidity("");
    if(concern.value.trim().length < 20) concern.setCustomValidity("Describe the concern in at least 20 characters.");
    else concern.setCustomValidity("");
    if(!$("barangay").value) $("barangay").setCustomValidity("Select the incident barangay.");
    else $("barangay").setCustomValidity("");
    if(!hasPhoto) photo.setCustomValidity("Attach a JPG or PNG photo up to 5 MB.");
    else photo.setCustomValidity("");
    form.reportValidity();
  }
});

$("count").textContent = $("concern").value.length;
$("count").style.color = $("concern").value.length >= 20 ? "#15803D" : "#B45309";
render();
scheduleDuplicateCheck();

const cooldownBanner = document.getElementById("cooldownBanner");
const submitConcernButton = document.getElementById("submitConcernButton");
if(cooldownBanner){
  let cooldownSeconds = Number(cooldownBanner.dataset.cooldownSeconds || 0);
  const accountSuspended = @json((bool) $accountSuspended);
  const cooldownTimer = document.getElementById("cooldownTimer");
  const updateCooldown = () => {
    const minutes = Math.floor(cooldownSeconds / 60);
    const seconds = cooldownSeconds % 60;
    cooldownTimer.textContent = String(minutes).padStart(2, "0") + ":" + String(seconds).padStart(2, "0");
    if(cooldownSeconds <= 0){
      if(submitConcernButton && !accountSuspended) submitConcernButton.disabled = false;
      return true;
    }
    return false;
  };
  if(!updateCooldown()) {
    const cooldownInterval = setInterval(() => {
      cooldownSeconds = Math.max(0, cooldownSeconds - 1);
      if(updateCooldown()) clearInterval(cooldownInterval);
    }, 1000);
  }
}
</script>

@endpush
