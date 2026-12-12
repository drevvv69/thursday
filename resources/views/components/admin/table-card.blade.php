@props([
    'title',
    'subtitle' => null,
    'count' => null,
    'actions' => null,
    'filters' => null,
    'footer' => null,
])

<section {{ $attributes->class(['admin-table-card']) }}>
    <header class="admin-table-card-header">
        <div class="admin-table-card-heading">
            <h2>{{ $title }}</h2>
            @if($subtitle)
                <p>{{ $subtitle }}</p>
            @endif
        </div>
        @if($count !== null || $actions)
            <div class="admin-table-card-actions">
                @if($count !== null)
                    <span class="admin-table-card-count">{{ $count }}</span>
                @endif
                {{ $actions }}
            </div>
        @endif
    </header>
    @if($filters)
        <div class="admin-table-card-filters">{{ $filters }}</div>
    @endif
    <div class="admin-table-card-content">{{ $slot }}</div>
    @if($footer)
        <footer class="admin-table-card-footer">{{ $footer }}</footer>
    @endif
</section>
