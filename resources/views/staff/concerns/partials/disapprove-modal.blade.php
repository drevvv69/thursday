@push('head')
<style>
  #disapproveConcern .disapprove-modal{max-width:600px;max-height:92vh;padding:0;overflow:auto}
  #disapproveConcern .disapprove-modal-head{position:sticky;top:0;z-index:1;margin:0;padding:12px 18px;background:#fff;border-bottom:1px solid #E2E8F0}
  #disapproveConcern .disapprove-modal-body{display:grid;gap:10px;padding:12px 18px}
  #disapproveConcern .disapprove-modal-body label{display:block;margin-bottom:6px;font-weight:600}
  #disapproveConcern .disapprove-modal-body .form-label{display:block;margin-bottom:6px;font-weight:600}
  #disapproveConcern .disapprove-modal-body select,
  #disapproveConcern .disapprove-modal-body textarea{width:100%}
  #disapproveConcern .disapprove-modal-body textarea{min-height:68px;resize:vertical}
  #disapproveConcern .category-options{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));grid-template-rows:repeat(3,auto);grid-auto-flow:column;gap:6px}
  #disapproveConcern .category-option{display:flex;align-items:flex-start;gap:8px;margin:0;padding:7px 9px;border:1px solid #E2E8F0;border-radius:8px;background:#fff;font-size:13px;line-height:1.35}
  #disapproveConcern .category-option input{margin-top:4px}
  #disapproveConcern .category-option span{font-weight:500}
  #disapproveConcern .violation-warning{padding:9px 11px;border:1px solid #FECACA;border-radius:8px;background:#FEF2F2;color:#991B1B;font-size:13px;line-height:1.45}
  #disapproveConcern .violation-warning p{margin:0}
  #disapproveConcern .disapprove-modal-footer{position:sticky;bottom:0;display:flex;justify-content:flex-end;gap:10px;padding:10px 18px;background:#F8FAFC;border-top:1px solid #E2E8F0}
  @media(max-width:520px){
    #disapproveConcern .category-options{grid-template-columns:1fr;grid-template-rows:none;grid-auto-flow:row}
  }
</style>
@endpush

@php($selectedCategories = old('categories', []))
@if(! is_array($selectedCategories))
  @php($selectedCategories = [])
@endif
@php($violationCategories = ['sexual_harassment', 'troll_spam', 'misinformation'])
@php($hasSelectedViolation = count(array_intersect($selectedCategories, $violationCategories)) > 0)
<div class="modal-back {{ $errors->hasAny(['categories', 'categories.0', 'categories.1', 'categories.2', 'remarks', 'disapprove']) ? 'open' : '' }}" id="disapproveConcern" role="dialog" aria-modal="true" aria-labelledby="disapproveTitle">
  <form class="modal disapprove-modal" method="POST" action="{{ route('staff.concerns.disapprove', $concern) }}">
    @csrf
    <div class="modal-head disapprove-modal-head"><h2 id="disapproveTitle">Disapprove concern</h2><button type="button" data-close aria-label="Close">×</button></div>
    <div class="disapprove-modal-body">
      @error('disapprove')<div class="error show" role="alert">{{ $message }}</div>@enderror
      <div>
        <span class="form-label" id="disapproveCategoriesLabel">Disapproval categories * <span class="muted small">(select up to 3)</span></span>
        <div class="category-options" role="group" aria-labelledby="disapproveCategoriesLabel" aria-describedby="disapproveCategoriesHelp">
          @foreach([
            'duplicate' => 'Duplicate concern (No violation)',
            'outside_jurisdiction' => 'Outside municipal jurisdiction (No violation)',
            'incomplete' => 'Incomplete or unclear details (No violation)',
            'sexual_harassment' => 'Sexual harassment / explicit content (Violation)',
            'troll_spam' => 'Trolls / spam / gibberish submission (Violation)',
            'misinformation' => 'Misinformation / false report (Violation)',
          ] as $key => $label)
            <label class="category-option">
              <input type="checkbox" name="categories[]" value="{{ $key }}" @checked(in_array($key, $selectedCategories, true))>
              <span>{{ $label }}</span>
            </label>
          @endforeach
        </div>
        <div id="disapproveCategoriesHelp" class="hint">Select one to three categories.</div>
        @error('categories')<div class="error show" role="alert">{{ $message }}</div>@enderror
        @foreach([0, 1, 2] as $categoryIndex)
          @error('categories.'.$categoryIndex)<div class="error show" role="alert">{{ $message }}</div>@enderror
        @endforeach
      </div>
      <div class="violation-warning" id="violationWarning" role="note" @unless($hasSelectedViolation) hidden @endunless>
        <p><strong>Strike notice:</strong> Selecting one or more violation categories records a single strike for this concern.</p>
      </div>
      <div>
        <label for="disapproveRemarks">Reason / Remarks for disapproval *</label>
        <div class="quick-fill-presets" role="group" aria-label="Quick-fill presets">
          <button type="button" class="btn outline" data-disapprove-preset-category="duplicate" data-disapprove-preset-remarks="Duplicate submission of an already active report for the same location and incident.">Duplicate Report</button>
          <button type="button" class="btn outline" data-disapprove-preset-category="incomplete" data-disapprove-preset-remarks="Submitted photo or location details are too blurry or incomplete to verify the concern.">Incomplete / Blurry Evidence</button>
          <button type="button" class="btn outline" data-disapprove-preset-category="outside_jurisdiction" data-disapprove-preset-remarks="Reported concern falls outside the jurisdiction and environmental mandate of MENRO Victoria.">Outside Jurisdiction</button>
          <button type="button" class="btn outline" data-disapprove-preset-category="troll_spam" data-disapprove-preset-remarks="Verified false, nuisance, or spam submission violating community reporting guidelines.">Spam / False Report (Strike)</button>
        </div>
        <div class="hint" id="disapprovePresetError" role="alert" hidden>Remove a category before using this preset; no more than three categories can be selected.</div>
        <textarea id="disapproveRemarks" name="remarks" minlength="20" maxlength="2000" required placeholder="Explain the decision and what needs to be corrected.">{{ old('remarks') }}</textarea>
        <div class="hint"><span id="disapproveCharacterCount" aria-live="polite">0</span> characters · at least 20 required</div>
        @error('remarks')<div class="error show" role="alert">{{ $message }}</div>@enderror
      </div>
    </div>
    <div class="disapprove-modal-footer"><button type="button" class="btn" data-close>Cancel</button><button type="submit" class="btn danger">Confirm disapproval</button></div>
  </form>
</div>

@push('scripts')
<script>
(() => {
  const categoryOptions = Array.from(document.querySelectorAll('input[name="categories[]"]'));
  const violationWarning = document.getElementById("violationWarning");
  const remarks = document.getElementById("disapproveRemarks");
  const characterCount = document.getElementById("disapproveCharacterCount");
  const presetError = document.getElementById("disapprovePresetError");
  const violationCategories = ["sexual_harassment", "troll_spam", "misinformation"];
  const updateCategories = () => {
    const selected = categoryOptions.filter((option) => option.checked);
    const selectedViolation = selected.some((option) => violationCategories.includes(option.value));
    if (violationWarning) violationWarning.hidden = !selectedViolation;
    if (presetError && selected.length < 3) presetError.hidden = true;
    categoryOptions.forEach((option) => {
      option.disabled = selected.length >= 3 && !option.checked;
    });
    if (categoryOptions[0]) {
      categoryOptions[0].setCustomValidity(selected.length ? "" : "Select at least one disapproval category.");
    }
  };
  const updateCharacterCount = () => {
    if (!remarks || !characterCount) return;
    const count = Array.from(remarks.value.trim()).length;
    characterCount.textContent = String(count);
    remarks.setCustomValidity(count >= 20 ? "" : "Please provide a reason with at least 20 characters.");
  };
  categoryOptions.forEach((option) => option.addEventListener("change", updateCategories));
  remarks?.addEventListener("input", updateCharacterCount);
  document.querySelectorAll("[data-disapprove-preset-category]").forEach((button) => {
    button.addEventListener("click", () => {
      const category = categoryOptions.find((option) => option.value === button.dataset.disapprovePresetCategory);
      const selectedCount = categoryOptions.filter((option) => option.checked).length;
      if (!category || (!category.checked && selectedCount >= 3)) {
        if (presetError) presetError.hidden = false;
        return;
      }

      if (presetError) presetError.hidden = true;
      if (!category.checked) category.checked = true;
      category.dispatchEvent(new Event("change", { bubbles: true }));
      remarks.value = button.dataset.disapprovePresetRemarks || "";
      remarks.dispatchEvent(new Event("input", { bubbles: true }));
      remarks.focus();
    });
  });
  updateCategories();
  updateCharacterCount();
})();
</script>
@endpush
