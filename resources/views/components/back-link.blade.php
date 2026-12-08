@props([
    'href' => null,
    'label' => 'Back',
    'closeDialog' => false,
])

@if($closeDialog)
<button type="button" onclick="this.closest('dialog').close()" {{ $attributes->merge(['class' => 'back-link']) }}>
@else
<a href="{{ $href }}" {{ $attributes->merge(['class' => 'back-link']) }}>
@endif
  <svg class="back-link-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    <path d="M19 12H5m7 7-7-7 7-7"/>
  </svg>
  <span>{{ $label }}</span>
@if($closeDialog)
</button>
@else
</a>
@endif
