<div class="ordinance-keyword-manager" data-keyword-manager>
  <div class="ordinance-keyword-heading">
    <div>
      <label>Ordinance keywords @if($requiredEntries)*@endif</label>
      <p class="hint">Each keyword or phrase needs one lexical class. A class contributes at most once to a match.</p>
    </div>
    <button class="btn small-btn" type="button" data-add-keyword>Add keyword</button>
  </div>
  @if($keywordErrors->isNotEmpty())
    <div class="error show" role="alert">
      <ul>@foreach($keywordErrors as $message)<li>{{ $message }}</li>@endforeach</ul>
    </div>
  @endif
  @if(empty($keywordRows))
    <p class="muted small" data-empty-keywords>No keywords added.</p>
  @endif
  <div class="ordinance-keyword-rows" data-keyword-rows>
    @foreach($keywordRows as $index => $keywordRow)
      <div class="ordinance-keyword-row" data-keyword-row>
        <div>
          <label for="{{ $fieldPrefix }}-keyword-{{ $index }}">Keyword or phrase *</label>
          <input id="{{ $fieldPrefix }}-keyword-{{ $index }}" name="keywords[{{ $index }}][keyword]" value="{{ $keywordRow['keyword'] ?? '' }}" maxlength="255" required>
        </div>
        <div>
          <label for="{{ $fieldPrefix }}-type-{{ $index }}">Word type *</label>
          <select class="form-select" id="{{ $fieldPrefix }}-type-{{ $index }}" name="keywords[{{ $index }}][word_type]" required>
            <option value="" disabled @selected(empty($keywordRow['word_type']))>Choose a word type</option>
            @foreach(config('ordinance_matching.word_type_labels') as $type => $label)
              <option value="{{ $type }}" @selected(($keywordRow['word_type'] ?? '') === $type)>{{ $label }}</option>
            @endforeach
          </select>
        </div>
        <button class="btn small-btn danger" type="button" data-remove-keyword aria-label="Remove keyword row">Remove</button>
      </div>
    @endforeach
  </div>
  <template data-keyword-template>
    <div class="ordinance-keyword-row" data-keyword-row>
      <div>
        <label for="{{ $fieldPrefix }}-keyword-__INDEX__">Keyword or phrase *</label>
        <input id="{{ $fieldPrefix }}-keyword-__INDEX__" name="keywords[__INDEX__][keyword]" maxlength="255" required>
      </div>
      <div>
        <label for="{{ $fieldPrefix }}-type-__INDEX__">Word type *</label>
        <select class="form-select" id="{{ $fieldPrefix }}-type-__INDEX__" name="keywords[__INDEX__][word_type]" required>
          <option value="" selected disabled>Choose a word type</option>
          @foreach(config('ordinance_matching.word_type_labels') as $type => $label)
            <option value="{{ $type }}">{{ $label }}</option>
          @endforeach
        </select>
      </div>
      <button class="btn small-btn danger" type="button" data-remove-keyword aria-label="Remove keyword row">Remove</button>
    </div>
  </template>
</div>
