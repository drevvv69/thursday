@props([
    'filters' => null,
    'actions' => null,
])

<div {{ $attributes->class(['table-toolbar']) }}>
    @if($filters)
        <div class="table-toolbar-filters">{{ $filters }}</div>
    @endif
    @if($actions)
        <div class="table-toolbar-actions">{{ $actions }}</div>
    @endif
    {{ $slot }}
</div>
