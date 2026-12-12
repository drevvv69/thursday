@props([
    'title',
    'subtitle' => null,
])

<header {{ $attributes->class(['admin-page-header']) }}>
    <div class="admin-page-header-copy">
        <h1>{{ $title }}</h1>
        @if($subtitle)
            <p>{{ $subtitle }}</p>
        @endif
    </div>
    @if($slot->isNotEmpty())
        <div class="admin-page-header-actions">{{ $slot }}</div>
    @endif
</header>
