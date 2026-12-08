@extends('layouts.citizen')
@section('title', 'Account Suspended')
@section('crumb', 'Account suspended')
@section('content')
<section class="card suspension-notice" aria-labelledby="suspension-title">
  <div class="submission-alert submission-alert--blocked" role="alert">
    <svg class="submission-alert-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 3 2.8 19a1.2 1.2 0 0 0 1 1.8h16.4a1.2 1.2 0 0 0 1-1.8L12 3Z" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M12 9v4m0 3h.01" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
    <div>
      <h1 id="suspension-title">Account Suspended</h1>
      <p>Your Citizen Portal access and concern submissions are currently suspended because your account has reached the maximum of three active strikes.</p>
    </div>
  </div>
  <div class="suspension-account-info">
    <div class="suspension-account-id">
      <div>
        <span class="suspension-info-label">{{ $accountIdentifierLabel }}</span>
        <strong>{{ $accountIdentifier ?: 'Not available' }}</strong>
      </div>
      @if($accountIdentifier)
        <button class="btn suspension-copy" id="copy-account-id" type="button" data-copy-value="{{ $accountIdentifier }}">Copy ID</button>
      @endif
    </div>
    <div class="suspension-references">
      <span class="suspension-info-label">Active strike references</span>
      @if($activeViolationReferences->isNotEmpty())
        <div class="suspension-reference-pills">
          @foreach($activeViolationReferences as $reference)
            <span class="suspension-reference-pill">{{ $reference }}</span>
          @endforeach
        </div>
      @else
        <span>No reference numbers available.</span>
      @endif
    </div>
    <span class="visually-hidden" id="copy-account-id-status" aria-live="polite"></span>
  </div>
  <h2>Request an account review</h2>
  <p>Contact Victoria Municipal Hall to ask about the decision or submit an appeal. Include your {{ $accountIdentifierLabel }} and the concern reference, if available.</p>
  <p><strong>Municipal Hall:</strong> <a class="suspension-phone" href="tel:0433984691">043-398-4691</a></p>
  <p class="muted">Dismissed violations are removed from the active strike count. If a violation was dismissed and your account remains suspended, contact the Municipal Hall for assistance.</p>
  <form method="POST" action="{{ route('logout') }}">
    @csrf
    <button class="btn suspension-signout" type="submit">Sign out</button>
  </form>
</section>
<style>
  .suspension-notice{max-width:760px;margin:32px auto;padding:28px}
  .suspension-notice h2{margin-top:24px}
  .suspension-notice .submission-alert h1{font-size:24px;margin:0 0 8px}
  .suspension-notice .submission-alert p{margin:0}
  .suspension-notice form{margin-top:24px}
  .suspension-account-info{margin-top:16px;padding:12px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;color:#334155}
  .suspension-account-id{display:flex;align-items:center;justify-content:space-between;gap:12px}
  .suspension-account-id strong,.suspension-references>span:last-child{overflow-wrap:anywhere}
  .suspension-info-label{display:block;margin-bottom:2px;color:#64748b;font-size:12px;font-weight:600}
  .suspension-copy,.suspension-signout{border:1px solid #cbd5e1;background:#fff;color:#334155}
  .suspension-copy:hover,.suspension-signout:hover{background:#f8fafc}
  .suspension-copy:focus-visible,.suspension-signout:focus-visible,.suspension-phone:focus-visible{outline:2px solid #2563eb;outline-offset:2px}
  .suspension-references{margin-top:10px;font-size:13px}
  .suspension-reference-pills{display:flex;flex-wrap:wrap;gap:4px}
  .suspension-reference-pill{display:inline-flex;align-items:center;padding:2px 8px;border:1px solid #fecaca;border-radius:4px;background:#fef2f2;color:#b91c1c;font-size:12px;font-weight:500;line-height:1.25}
  .suspension-phone{border-radius:2px;color:#334155;text-decoration:underline;text-decoration-color:#cbd5e1;text-underline-offset:2px;transition:color .15s ease,text-decoration-color .15s ease}
  .suspension-phone:hover{color:#0f172a;text-decoration-color:#64748b}
  @media(max-width:600px){.suspension-notice{margin:16px auto;padding:20px}}
</style>
@endsection

@push('scripts')
<script>
document.getElementById('copy-account-id')?.addEventListener('click', async event => {
  const button = event.currentTarget;
  const status = document.getElementById('copy-account-id-status');

  try {
    if (!navigator.clipboard?.writeText) throw new Error('Clipboard access is unavailable.');
    await navigator.clipboard.writeText(button.dataset.copyValue);
    button.textContent = 'Copied';
    status.textContent = 'Account ID copied.';
  } catch {
    status.textContent = 'Could not copy automatically. Please select and copy the ID above.';
  }
});
</script>
@endpush
