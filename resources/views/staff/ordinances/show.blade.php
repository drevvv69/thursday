{{-- SB ordinance record and editable metadata. --}}
@extends('layouts.staff')
@section('title', $ordinance->number)
@section('heading', $ordinance->number)
@section('lead', 'Ordinance details, publication information, and PDF preview.')
@section('crumb', 'Ordinance detail')
@section('crumb-parent', auth()->user()->isEnvironmentCommitteeMember() ? 'Environmental Ordinances' : 'Ordinances')
@section('crumb-parent-url', route('staff.ordinances.index'))
@section('back-url', route('staff.ordinances.index'))
@section('back-label', 'Back to ordinances')

@section('content')
@php
    $cats = config('concerns.categories');
    $isStaff = auth()->user()->isStaff();
    $editing = $isStaff && ($errors->any() || request()->boolean('edit'));
    $publisherError = $errors->first('published_by') ?: $errors->first('published_by.*');
    $selectedAuthorIds = collect(old('published_by', array_map('strval', $authorIds)))->map(fn ($id) => (string) $id)->all();
    $selectedCategory = old('category', $ordinance->category);
    $selectedStatus = old('status', $ordinance->status);
    $sections = $ordinance->sections ?? [];
    $keywordRows = old('keywords', $ordinance->keywordEntries
        ->map(fn ($entry) => ['keyword' => $entry->keyword, 'word_type' => $entry->word_type])
        ->all());
    $keywordErrors = collect($errors->getBag('default')->getMessages())
        ->filter(fn ($messages, $key) => $key === 'keywords' || str_starts_with($key, 'keywords.'))
        ->flatten()
        ->values();
@endphp
<article class="ordinance-document staff-ordinance-document victoria-table">
  <header class="ordinance-record-head">
    <div class="ordinance-record-meta">
      <span>Date enacted</span>
      <strong class="victoria-date">{{ $ordinance->enacted_on?->format('d M Y') ?? 'Not provided' }}</strong>
    </div>
    @if($isStaff)
      <button class="btn primary" type="button" id="editOrdinanceBtn" aria-expanded="{{ $editing ? 'true' : 'false' }}" aria-controls="ordinanceEditPanel">{{ $editing ? 'Editing record' : 'Edit ordinance' }}</button>
    @endif
  </header>

  @if(str_starts_with($ordinance->number, 'Demo Ordinance'))
    <div class="callout amber staff-ordinance-demo"><b>Demo data</b>This record is sample content, not an official municipal record.</div>
  @endif

  <div class="ordinance-overview">
    <section class="ordinance-primary-details">
      <div class="ordinance-detail-label">Ordinance title</div>
      <h2>{{ $ordinance->title }}</h2>
      <dl class="ordinance-meta-list">
        <div><dt>Category</dt><dd><span class="chip {{ $cats[$ordinance->category]['cls'] ?? 'other' }}">{{ $ordinance->categoryDisplayName() }}</span></dd></div>
        <div><dt>Status</dt><dd class="victoria-status"><span class="badge victoria-status-badge {{ $ordinance->statusClass() }}">{{ $ordinance->status }}</span></dd></div>
      </dl>
    </section>

    <section class="ordinance-secondary-details">
      <dl class="ordinance-meta-list">
        <div><dt>Fiscal year</dt><dd>{{ $ordinance->enacted_on?->format('Y') ?? 'Not provided' }}</dd></div>
        <div><dt>Published by</dt><dd>{{ $ordinance->published_by ?: 'Not provided' }}</dd></div>
      </dl>
      @php
        $fileExtension = $fileAvailable
            ? strtolower(pathinfo($ordinance->file_name ?: $ordinance->file_path ?: '', PATHINFO_EXTENSION))
            : 'pdf';
        $fileBadge = $fileExtension === 'pdf' ? 'PDF' : (in_array($fileExtension, ['doc', 'docx'], true) ? 'WORD' : 'PDF');
      @endphp
      <a class="ordinance-download" href="{{ route('ordinances.preview', $ordinance) }}" target="_blank" rel="noopener">
        <span aria-hidden="true">↓</span> {{ $fileExtension === 'pdf' ? 'Open PDF' : (in_array($fileExtension, ['doc', 'docx'], true) ? 'Download Word' : 'Open PDF') }}
      </a>
    </section>
  </div>

  @if($fileAvailable && in_array($fileExtension, ['doc', 'docx'], true))
    <section class="ordinance-pdf-preview ordinance-word-preview" aria-labelledby="ordinanceDocumentTitle">
      <div class="ordinance-pdf-heading">
        <h2 id="ordinanceDocumentTitle">Ordinance Word Document</h2>
      </div>
      <div class="ordinance-document-card">
        <span class="ordinance-file-badge">{{ $fileBadge }}</span>
        <div>
          <strong>{{ $ordinance->file_name ?: 'Ordinance document' }}</strong>
          <p class="muted small">Word documents are downloaded for secure viewing.</p>
        </div>
        <a class="btn primary" href="{{ route('ordinances.preview', $ordinance) }}" target="_blank" rel="noopener">Download {{ $fileBadge }}</a>
      </div>
    </section>
  @else
  <section class="ordinance-pdf-preview" aria-labelledby="ordinancePdfTitle">
    <div class="ordinance-pdf-heading">
      <h2 id="ordinancePdfTitle">Ordinance PDF</h2>
      @unless($fileAvailable)
        <span class="ordinance-preview-note">Preview generated from the saved ordinance text.</span>
      @endunless
    </div>
    <iframe
      class="ordinance-pdf-frame"
      src="{{ route('ordinances.preview', $ordinance) }}#toolbar=0&navpanes=0&view=FitH"
      title="PDF preview of {{ $ordinance->number }}"
      loading="lazy"
    ></iframe>
  </section>
  @endif

  @if($isStaff)
  <section class="staff-ordinance-edit-panel" id="ordinanceEditPanel" @unless($editing) hidden @endunless aria-labelledby="editOrdinanceTitle">
    <div class="staff-ordinance-edit-heading">
      <h2 id="editOrdinanceTitle">Edit ordinance record</h2>
    </div>
    <form class="ordinance-edit-form ordinance-form-grid" id="ordinanceEditForm" method="POST" action="{{ route('staff.ordinances.update', $ordinance) }}" enctype="multipart/form-data">
      @csrf
      @method('PUT')

      <div class="ordinance-form-field">
        <label for="eNo">Ordinance number *</label>
        <input type="text" id="eNo" name="number" value="{{ old('number', $ordinance->number) }}" maxlength="40" class="{{ $errors->has('number') ? 'invalid' : '' }}" @if($errors->has('number')) aria-invalid="true" aria-describedby="eNoError" @endif>
        @error('number')<div class="error show" id="eNoError" role="alert">{{ $message }}</div>@enderror
      </div>
      <div class="ordinance-form-field">
        <label for="eEnacted">Date enacted</label>
        <input type="date" id="eEnacted" name="enacted_on" value="{{ old('enacted_on', $ordinance->enacted_on?->format('Y-m-d')) }}" class="{{ $errors->has('enacted_on') ? 'invalid' : '' }}" @if($errors->has('enacted_on')) aria-invalid="true" aria-describedby="eEnactedError" @endif>
        @error('enacted_on')<div class="error show" id="eEnactedError" role="alert">{{ $message }}</div>@enderror
      </div>

      <div class="ordinance-form-field ordinance-form-span-two">
        <label for="eTitle">Title *</label>
        <textarea id="eTitle" name="title" rows="3" maxlength="313" class="ordinance-title-input {{ $errors->has('title') ? 'invalid' : '' }}" placeholder="Enter the full ordinance title" @if($errors->has('title')) aria-invalid="true" aria-describedby="eTitleError" @endif>{{ old('title', $ordinance->title) }}</textarea>
        @error('title')<div class="error show" id="eTitleError" role="alert">{{ $message }}</div>@enderror
      </div>

      <div class="ordinance-form-field ordinance-form-span-two">
        <fieldset id="ePublisher" class="ordinance-author-picker {{ $publisherError ? 'invalid' : '' }}" aria-describedby="ePublisherHint{{ $publisherError ? ' ePublisherError' : '' }}">
          <legend>Authors / published by</legend>
          @foreach($sbMembers as $member)
            <label class="ordinance-author-option" for="ePublisher-{{ $member->id }}">
              <input id="ePublisher-{{ $member->id }}" type="checkbox" name="published_by[]" value="{{ $member->id }}" @checked(in_array((string) $member->id, $selectedAuthorIds, true))>
              <span>{{ $member->name }}@if($member->trashed())<small>Deleted account</small>@elseif(! $member->is_active)<small>{{ ucfirst($member->status ?: 'inactive') }}</small>@endif</span>
            </label>
          @endforeach
        </fieldset>
        <p class="hint" id="ePublisherHint">Check every SB member account who authored this ordinance.</p>
        @if($publisherError)<div class="error show" id="ePublisherError" role="alert">{{ $publisherError }}</div>@endif
      </div>

      <div class="ordinance-form-field">
        <label for="eCat">Category *</label>
        <select id="eCat" name="category" class="form-select {{ $errors->has('category') ? 'invalid' : '' }}" @if($errors->has('category')) aria-invalid="true" aria-describedby="eCatError" @endif>
          @foreach($cats as $k => $c)
            @if(($c['selectable'] ?? true) || $k === $ordinance->category)
              <option value="{{ $k }}" @selected($selectedCategory === $k)>{{ $c['label'] }}</option>
            @endif
          @endforeach
        </select>
        @error('category')<div class="error show" id="eCatError" role="alert">{{ $message }}</div>@enderror
      </div>
      <div class="ordinance-form-field">
        <label for="eStatus">Status *</label>
        <select id="eStatus" name="status" class="form-select {{ $errors->has('status') ? 'invalid' : '' }}" @if($errors->has('status')) aria-invalid="true" aria-describedby="eStatusError" @endif>
          @foreach(\App\Models\Ordinance::STATUSES as $s)
            <option value="{{ $s }}" @selected($selectedStatus === $s)>{{ $s }}</option>
          @endforeach
        </select>
        @error('status')<div class="error show" id="eStatusError" role="alert">{{ $message }}</div>@enderror
      </div>

      <div class="ordinance-form-field ordinance-form-span-two">
        @include('staff.ordinances.partials.keyword-editor', ['fieldPrefix' => 'e', 'keywordRows' => $keywordRows, 'keywordErrors' => $keywordErrors, 'requiredEntries' => false])
      </div>
      <div class="ordinance-form-field">
        <label for="eFile">Replace ordinance document (PDF or Word) (optional)</label>
        <div class="ordinance-file-control" data-file-picker>
          <div class="ordinance-file-row">
            <input type="file" id="eFile" name="file" accept=".pdf,.doc,.docx,application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document" class="{{ $errors->has('file') ? 'invalid' : '' }}" @if($errors->has('file')) aria-invalid="true" aria-describedby="eFileError" @endif data-file-input>
            <button class="btn small-btn ordinance-file-clear" type="button" data-file-clear hidden>Remove selected file</button>
          </div>
          <p class="hint ordinance-file-hint" data-file-status aria-live="polite">Choose a PDF or Word file (.pdf, .doc, .docx) up to 20 MB.</p>
          <p class="hint ordinance-file-hint" data-current-file>
            @if($ordinance->file_name)Current file: {{ $ordinance->file_name }}. It stays attached unless you replace it.@else No document is currently attached.@endif
          </p>
        </div>
        @error('file')<div class="error show" id="eFileError" role="alert">{{ $message }}</div>@enderror
      </div>

      <div class="modal-actions ordinance-form-span-two">
        <button class="btn" type="button" id="cancelOrdinanceEdit">Cancel</button>
        <button class="btn primary" type="submit">Save changes</button>
      </div>
    </form>
  </section>
  @endif

</article>
@endsection

@push('scripts')
<script>
(() => {
  const editPanel = document.getElementById('ordinanceEditPanel');
  const editForm = document.getElementById('ordinanceEditForm');
  const headerBtn = document.getElementById('editOrdinanceBtn');
  const cancelBtn = document.getElementById('cancelOrdinanceEdit');
  const titleInput = document.getElementById('eTitle');
  if (!editPanel || !editForm || !headerBtn || !cancelBtn) return;

  const setEditing = (open) => {
    editPanel.hidden = !open;
    headerBtn.textContent = open ? 'Editing record' : 'Edit ordinance';
    headerBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (open && titleInput) {
      titleInput.focus();
      titleInput.select();
    }
  };

  headerBtn.addEventListener('click', () => setEditing(editPanel.hidden));
  cancelBtn.addEventListener('click', () => setEditing(false));
})();
</script>
@endpush
