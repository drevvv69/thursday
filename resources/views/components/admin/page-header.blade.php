@props([
    'title',
    'subtitle' => null,
])

<header {{ $attributes->class(['admin-page-header']) }}>
    <div class="admin-page-header-copy">
        <h1>{{ html_entity_decode($title, ENT_QUOTES | ENT_HTML5, 'UTF-8') }}</h1>
        @if($subtitle)
            <p>{{ $subtitle }}</p>
        @endif
    </div>
    @if($slot->isNotEmpty())
        <div class="admin-page-header-actions">{{ $slot }}</div>
    @endif
</header>
