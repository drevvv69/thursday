@extends('layouts.citizen')
@section('title','Similar Concern')
@section('crumb', 'Similar concern')
@section('crumb-parent', 'Submit a concern')
@section('crumb-parent-url', route('concerns.create'))
@section('back-url', route('concerns.create'))
@section('back-label', 'Back to submit concern')
@section('content')
<section class="card" role="dialog" aria-modal="true" aria-labelledby="duplicateTitle">
  <h1 id="duplicateTitle">A similar active report was found</h1>
  <p class="lead">Compare the master ticket below. Linking helps staff see community reports together and does not add a strike.</p>
  <div class="status-box">
    <b>{{ $concern->reference }}</b>
    <p><strong>{{ $concern->title ?: 'Concern report' }}</strong><br>{{ $concern->barangay }} • {{ $concern->description }}</p>
  </div>
  @error('duplicate')<div class="error show" role="alert">{{ $message }}</div>@enderror
  <form method="POST" action="{{ route('concerns.store') }}" class="actions">
    @csrf
    <input type="hidden" name="agree" value="1">
    <input type="hidden" name="duplicate_confirmed" value="1">
    <input type="hidden" name="duplicate_concern_id" value="{{ $concern->id }}">
    <button type="submit" class="btn primary">Link to Existing Master Report</button>
  </form>
  <form method="POST" action="{{ route('concerns.store') }}" class="actions" style="margin-top:10px">
    @csrf
    <input type="hidden" name="agree" value="1">
    <input type="hidden" name="duplicate_different" value="1">
    <button type="submit" class="btn">This is different — submit as a new ticket</button>
  </form>
</section>
@endsection
