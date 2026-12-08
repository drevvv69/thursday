@extends('layouts.citizen')
@section('title','Similar Concern')
@section('crumb', 'Similar concern')
@section('crumb-parent', 'Submit a concern')
@section('crumb-parent-url', route('concerns.create'))
@section('back-url', route('concerns.create'))
@section('back-label', 'Back to submit concern')
@section('content')
<section class="card" role="dialog" aria-modal="true" aria-labelledby="duplicateTitle">
  <h1 id="duplicateTitle">A similar concern was already reported</h1>
  <p class="lead">An open concern in the same area may describe the same problem.</p>
  <div class="status-box">
    <b>{{ $concern->reference }}</b>
    <p><strong>{{ $concern->title ?: 'Concern report' }}</strong><br>{{ $concern->barangay }} • {{ $concern->description }}</p>
  </div>
  @error('submission_limit')<div class="error show" role="alert">{{ $message }}</div>@enderror
  <form method="POST" action="{{ route('concerns.store') }}" class="actions">
    @csrf
    <input type="hidden" name="agree" value="1">
    <input type="hidden" name="duplicate_confirmed" value="1">
    <input type="hidden" name="duplicate_concern_id" value="{{ $concern->id }}">
    <button type="submit" class="btn primary">This is the same problem (add my report)</button>
  </form>
  <form method="POST" action="{{ route('concerns.store') }}" class="actions" style="margin-top:10px">
    @csrf
    <input type="hidden" name="agree" value="1">
    <input type="hidden" name="duplicate_different" value="1">
    <button type="submit" class="btn">No, this is different</button>
  </form>
</section>
@endsection
