@extends('layouts.admin')
@section('title','Barangay')
@section('heading','Barangay')
@section('lead','Maintain citizen and staff barangay records.')

@section('heading-actions')
  <button type="button" class="btn primary" data-open="createBarangay">+ Add Barangay</button>
@endsection

@section('content')
@if($errors->any())
  <div class="flash err" role="alert">
    <b>Please check the following:</b>
    <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
  </div>
@endif
<section class="row g-3 shared-kpi-grid" aria-label="Barangay summary">
  <x-kpi-card label="Total barangays" :value="number_format((int) $barangayStats->total)" primary>
    <x-slot:icon><svg viewBox="0 0 24 24"><path d="M3 21h18M5 21V7l7-4 7 4v14M9 10h1m4 0h1m-6 4h1m4 0h1"/></svg></x-slot:icon>
  </x-kpi-card>
  <x-kpi-card label="Active barangays" :value="number_format((int) $barangayStats->active)">
    <x-slot:icon><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="m8 12 2.5 2.5L16 9"/></svg></x-slot:icon>
  </x-kpi-card>
  <x-kpi-card label="Inactive barangays" :value="number_format((int) $barangayStats->inactive)">
    <x-slot:icon><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M8 8l8 8M16 8l-8 8"/></svg></x-slot:icon>
  </x-kpi-card>
</section>
<x-admin.table-card
  title="Barangay register"
  subtitle="Search and manage municipal barangay records."
>
  <x-slot:actions>
    <x-data-toolbar
      :count="$barangays->total().' barangays'"
      :csv-url="route('admin.barangays.export.csv', request()->query())"
      :pdf-url="route('admin.barangays.export.pdf', request()->query())"
    />
  </x-slot:actions>
  <x-slot:filters>
    <form class="admin-filter-bar barangay-filters" method="GET" action="{{ route('admin.barangays.index') }}">
      <label class="admin-filter-field admin-filter-search" for="barangay-search">Search barangays
        <input id="barangay-search" type="search" name="q" value="{{ $q }}" placeholder="Search barangay name">
      </label>
      <label class="admin-filter-field" for="barangay-status">Status
        <select class="form-select" id="barangay-status" name="status">
          <option value="">All statuses</option>
          <option value="active" @selected($status==='active')>Active</option>
          <option value="inactive" @selected($status==='inactive')>Inactive</option>
        </select>
      </label>
      <div class="admin-filter-actions">
        <button type="submit" class="btn primary">Filter</button>
        <a class="btn admin-filter-reset" href="{{ route('admin.barangays.index') }}">Reset</a>
      </div>
    </form>
  </x-slot:filters>
  <div class="table-wrap">
    <table class="table responsive-table" data-sortable>
      <caption>Municipal barangays</caption>
      <thead>
        <tr>
          <th scope="col" data-sort-type="text">Name</th>
          <th scope="col" data-sort-type="number">Latitude</th>
          <th scope="col" data-sort-type="number">Longitude</th>
          <th scope="col" data-sort-type="text">Status</th>
          <th scope="col">ACTIONS</th>
        </tr>
      </thead>
      <tbody>
      @forelse($barangays as $barangay)
        <tr>
          <td data-label="Name"><b>{{ $barangay->name }}</b></td>
          <td data-label="Latitude">{{ number_format($barangay->latitude,7) }}</td>
          <td data-label="Longitude">{{ number_format($barangay->longitude,7) }}</td>
          <td data-label="Status"><span class="pill {{ $barangay->is_active?'green':'grey' }}">{{ $barangay->is_active?'Active':'Inactive' }}</span></td>
          <td data-label="Actions">
            <details class="row-actions">
              <summary class="btn small-btn" aria-label="Manage barangay {{ $barangay->name }}">Manage</summary>
              <div class="row-actions-menu">
                <button type="button" class="btn small-btn" data-open="edit-b-{{ $barangay->id }}">Edit</button>
                <form method="POST" action="{{ route('admin.barangays.toggle',$barangay) }}">@csrf<button type="submit" class="btn small-btn">{{ $barangay->is_active?'Deactivate':'Reactivate' }}</button></form>
                @if(! $barangay->is_active)<form method="POST" action="{{ route('admin.barangays.destroy',$barangay) }}">@csrf @method('DELETE')<button type="submit" class="btn small-btn danger">Delete</button></form>@endif
              </div>
            </details>
          </td>
        </tr>
      @empty
        <tr><td colspan="5" class="empty">No barangays match the filters.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
  <x-slot:footer>
    <span>
      @if($barangays->hasPages())
        Showing {{ $barangays->firstItem() }}–{{ $barangays->lastItem() }} of {{ $barangays->total() }} barangays
      @else
        Showing all {{ $barangays->total() }} {{ \Illuminate\Support\Str::plural('barangay', $barangays->total()) }}
      @endif
    </span>
    @if($barangays->hasPages())
      <span class="pager">
        @if($barangays->onFirstPage())<span>Previous</span>@else<a href="{{ $barangays->previousPageUrl() }}">Previous</a>@endif
        @if($barangays->hasMorePages())<a href="{{ $barangays->nextPageUrl() }}">Next</a>@else<span>Next</span>@endif
      </span>
    @endif
  </x-slot:footer>
</x-admin.table-card>
@foreach($barangays as $barangay)
<dialog id="edit-b-{{ $barangay->id }}" class="dialog"><form method="POST" action="{{ route('admin.barangays.update',$barangay) }}" class="stack">@csrf @method('PUT')<input type="hidden" name="barangay_id" value="{{ $barangay->id }}"><x-back-link close-dialog label="Back to barangays" class="dialog-back-link" /><h2>Edit barangay</h2>
<label for="bn-{{ $barangay->id }}">Name *</label><input id="bn-{{ $barangay->id }}" name="name" value="{{ old('barangay_id') == $barangay->id ? old('name', $barangay->name) : $barangay->name }}" required @if(old('barangay_id') == $barangay->id && $errors->has('name')) aria-invalid="true" aria-describedby="bn-error-{{ $barangay->id }}" @endif>
@if(old('barangay_id') == $barangay->id)@error('name')<div class="error show" id="bn-error-{{ $barangay->id }}" role="alert">{{ $message }}</div>@enderror @endif
<label for="bl-{{ $barangay->id }}">Latitude *</label><input id="bl-{{ $barangay->id }}" name="latitude" value="{{ old('barangay_id') == $barangay->id ? old('latitude', $barangay->latitude) : $barangay->latitude }}" required @if(old('barangay_id') == $barangay->id && $errors->has('latitude')) aria-invalid="true" aria-describedby="bl-error-{{ $barangay->id }}" @endif>
@if(old('barangay_id') == $barangay->id)@error('latitude')<div class="error show" id="bl-error-{{ $barangay->id }}" role="alert">{{ $message }}</div>@enderror @endif
<label for="bo-{{ $barangay->id }}">Longitude *</label><input id="bo-{{ $barangay->id }}" name="longitude" value="{{ old('barangay_id') == $barangay->id ? old('longitude', $barangay->longitude) : $barangay->longitude }}" required @if(old('barangay_id') == $barangay->id && $errors->has('longitude')) aria-invalid="true" aria-describedby="bo-error-{{ $barangay->id }}" @endif>
@if(old('barangay_id') == $barangay->id)@error('longitude')<div class="error show" id="bo-error-{{ $barangay->id }}" role="alert">{{ $message }}</div>@enderror @endif
<div class="actions"><button type="submit" class="btn primary">Save</button></div></form></dialog>
@endforeach
<dialog id="createBarangay" class="dialog"><form method="POST" action="{{ route('admin.barangays.store') }}" class="stack">@csrf<h2>Add barangay</h2>
<label for="bname">Name *</label><input id="bname" name="name" value="{{ old('barangay_id') ? '' : old('name') }}" required @if(!old('barangay_id') && $errors->has('name')) aria-invalid="true" aria-describedby="bname-error" @endif>
@if(!old('barangay_id'))@error('name')<div class="error show" id="bname-error" role="alert">{{ $message }}</div>@enderror @endif
<label for="blat">Latitude *</label><input id="blat" name="latitude" value="{{ old('barangay_id') ? '' : old('latitude') }}" required placeholder="13.1770" @if(!old('barangay_id') && $errors->has('latitude')) aria-invalid="true" aria-describedby="blat-error" @endif>
@if(!old('barangay_id'))@error('latitude')<div class="error show" id="blat-error" role="alert">{{ $message }}</div>@enderror @endif
<label for="blng">Longitude *</label><input id="blng" name="longitude" value="{{ old('barangay_id') ? '' : old('longitude') }}" required placeholder="121.2780" @if(!old('barangay_id') && $errors->has('longitude')) aria-invalid="true" aria-describedby="blng-error" @endif>
@if(!old('barangay_id'))@error('longitude')<div class="error show" id="blng-error" role="alert">{{ $message }}</div>@enderror @endif
<div class="actions"><button type="button" class="btn" onclick="this.closest('dialog').close()">Cancel</button><button type="submit" class="btn primary">Add barangay</button></div></form></dialog>
@endsection
@push('scripts')
@if($errors->any())
<script>
  @if(old('barangay_id'))
    document.getElementById('edit-b-' + @json(old('barangay_id')))?.showModal();
  @else
    document.getElementById('createBarangay')?.showModal();
  @endif
</script>
@endif
@endpush
