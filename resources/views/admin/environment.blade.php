@extends('layouts.admin')
@section('title', 'Concern Categories')
@section('heading', 'Concern Categories')
@section('lead', 'Manage the categories used to organize citizen concerns.')
@section('content')
@if($errors->any())
  <div class="flash err" role="alert">
    <b>Please check the following:</b>
    <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
  </div>
@endif

<section class="card environment-categories-card">
  <div class="card-head environment-category-heading">
    <div>
      <h2>Concern categories</h2>
      <p class="muted small">These categories are available for organizing Environment-sector concerns.</p>
    </div>
    <button type="button" class="btn primary" data-open="createEnvironmentCategory">+ Add category</button>
  </div>

  <form class="environment-filters" method="GET" action="{{ route('admin.environment.index') }}">
    <div>
      <label for="environment-category-search">Search</label>
      <input type="search" id="environment-category-search" name="q" value="{{ $q }}" placeholder="Category name">
    </div>
    <div>
      <label for="environment-category-status">Status</label>
      <select class="form-select" id="environment-category-status" name="status">
        <option value="">All statuses</option>
        <option value="active" @selected($status === 'active')>Active</option>
        <option value="inactive" @selected($status === 'inactive')>Inactive</option>
      </select>
    </div>
    <div class="environment-filter-actions">
      <button class="btn primary" type="submit">Filter</button>
      <a class="btn" href="{{ route('admin.environment.index') }}">Reset</a>
    </div>
  </form>

  <div class="table-wrap">
  <table class="table responsive-table" data-sortable>
    <caption>Environment-sector concern categories</caption>
    <thead>
      <tr>
        <th scope="col" data-sort-type="text">Name</th>
        <th scope="col" data-sort-disabled="true">Sector</th>
        <th scope="col" data-sort-type="text">Status</th>
        <th scope="col" data-sort-disabled="true">Actions</th>
      </tr>
    </thead>
    <tbody>
      @forelse($categories as $category)
        <tr>
          <td data-label="Name"><b>{{ $category->name }}</b></td>
          <td data-label="Sector"><span class="tag">Environment sector</span></td>
          <td data-label="Status"><span class="pill {{ $category->is_active ? 'green' : 'grey' }}">{{ $category->is_active ? 'Active' : 'Inactive' }}</span></td>
          <td data-label="Actions">
            <details class="row-actions">
              <summary class="btn small-btn" aria-label="Actions for {{ $category->name }}">Actions</summary>
              <div class="row-actions-menu">
                <button type="button" class="btn small-btn" data-open="editEnvironmentCategory{{ $category->id }}">Edit</button>
                @if($category->key !== 'other')
                  <form method="POST" action="{{ route('admin.environment.categories.toggle', $category) }}" data-confirm="{{ $category->is_active ? 'Deactivate this category? It will no longer be available for new concerns.' : 'Reactivate this category?' }}">
                    @csrf
                    <button type="submit" class="btn small-btn">{{ $category->is_active ? 'Deactivate' : 'Reactivate' }}</button>
                  </form>
                @else
                  <span class="muted small">Others cannot be deactivated.</span>
                @endif
              </div>
            </details>
          </td>
        </tr>
      @empty
        <tr><td colspan="4" class="empty">No categories match your filters.</td></tr>
      @endforelse
    </tbody>
  </table>
  </div>
</section>

@foreach($categories as $category)
  <dialog id="editEnvironmentCategory{{ $category->id }}" class="dialog">
    <form method="POST" action="{{ route('admin.environment.categories.update', $category) }}" class="stack">
      @csrf
      @method('PUT')
      <h2>Edit environment category</h2>
      <label for="environmentCategoryName{{ $category->id }}">Name *</label>
      <input id="environmentCategoryName{{ $category->id }}" name="name" required value="{{ $category->name }}">
      <div class="actions">
        <button type="button" class="btn" data-close>Cancel</button>
        <button type="submit" class="btn primary">Save category</button>
      </div>
    </form>
  </dialog>
@endforeach

<dialog id="createEnvironmentCategory" class="dialog">
  <form method="POST" action="{{ route('admin.environment.categories.store') }}" class="stack">
    @csrf
    <h2>New environment category</h2>
    <label for="environmentCategoryName">Name *</label>
    <input id="environmentCategoryName" name="name" required placeholder="Required">
    <label for="environmentCategoryKey">Key *</label>
    <input id="environmentCategoryKey" name="key" required placeholder="Letters, numbers, and underscores">
    <label for="environmentCategoryColor">Color</label>
    <input id="environmentCategoryColor" name="color" value="#64748b">
    <label for="environmentCategoryKeywords">English keywords</label>
    <input id="environmentCategoryKeywords" name="keywords_en" placeholder="garbage, waste">
    <div class="actions">
      <button type="button" class="btn" data-close>Cancel</button>
      <button type="submit" class="btn primary">Add category</button>
    </div>
  </form>
</dialog>
@endsection
