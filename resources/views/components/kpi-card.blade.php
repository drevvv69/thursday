@props([
    'label',
    'value',
    'href' => null,
    'detail' => null,
    'primary' => false,
    'active' => false,
    'warning' => false,
    'cardClass' => '',
    'valueClass' => '',
])

<div class="col-12 col-sm-6 col-xl-3">
  @if($href)
    <a class="shared-kpi-card {{ $primary ? 'shared-kpi-card--primary' : '' }} {{ $warning ? 'shared-kpi-card--warning' : '' }} {{ $cardClass }}" href="{{ $href }}" @if($active) aria-current="page" @endif>
  @else
    <article class="shared-kpi-card {{ $primary ? 'shared-kpi-card--primary' : '' }} {{ $warning ? 'shared-kpi-card--warning' : '' }} {{ $cardClass }}">
  @endif
      <span class="shared-kpi-copy">
        <span class="shared-kpi-label">{{ $label }}</span>
        <strong class="shared-kpi-value {{ $valueClass }}">{{ $value }}</strong>
        @if($detail !== null && $detail !== '')
          <span class="shared-kpi-detail">{{ $detail }}</span>
        @endif
      </span>
      <span class="shared-kpi-icon" aria-hidden="true">{{ $icon ?? '' }}</span>
  @if($href)
    </a>
  @else
    </article>
  @endif
</div>
