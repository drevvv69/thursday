@props([
    'title',
    'subtitle' => null,
])

<header {{ $attributes->class(['page-section-header']) }}>
    <h2>{{ $title }}</h2>
    @if($subtitle)
        <p>{{ $subtitle }}</p>
    @endif
    {{ $slot }}
</header>
