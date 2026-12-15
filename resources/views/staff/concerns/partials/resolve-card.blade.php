<section class="card staff-detail-card concern-resolution-card">
  <h2>Complete field action</h2>
  <p>Record the verified outcome to close this concern.</p>
  <form method="POST" action="{{ route('staff.concerns.resolve', $concern) }}">
    @csrf
    <div class="quick-fill-presets concern-resolution-presets" role="group" aria-label="Resolution outcome presets">
      <button type="button" class="btn outline" data-resolution-preset="Area cleaned and cleared. MENRO verified the reported site during a field inspection, confirmed the waste was removed, and checked the applicable RA 11032 service target before documenting this outcome.">Area Cleaned &amp; Cleared</button>
      <button type="button" class="btn outline" data-resolution-preset="Citation or notice issued. MENRO verified the violation on site, documented the enforcement action taken, and checked the applicable RA 11032 service target before recording this outcome.">Citation / Notice Issued</button>
      <button type="button" class="btn outline" data-resolution-preset="Barangay action verified. MENRO confirmed on site with the concerned barangay that corrective action was completed, then checked the applicable RA 11032 service target before documenting this result.">Barangay Action Verified</button>
    </div>
    <label for="resolution-remarks">Resolution remarks *</label>
    <textarea id="resolution-remarks" name="resolution_note" minlength="20" maxlength="2000" required placeholder="Describe the verified field outcome">{{ old('resolution_note') }}</textarea>
    @error('resolution_note')<div class="error" role="alert">{{ $message }}</div>@enderror
    <div class="staff-detail-actions">
      <button class="btn concern-resolve-submit" type="submit">Mark as Resolved</button>
    </div>
  </form>
</section>

@push('scripts')
  <script>
    document.querySelectorAll("[data-resolution-preset]").forEach((button) => {
      button.addEventListener("click", () => {
        const remarks = button.closest(".concern-resolution-card")?.querySelector('textarea[name="resolution_note"]');
        if (!remarks) return;
        remarks.value = button.dataset.resolutionPreset || "";
        remarks.dispatchEvent(new Event("input", { bubbles: true }));
        remarks.setCustomValidity("");
        remarks.focus();
      });
    });
  </script>
@endpush
