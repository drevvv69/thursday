@props([
    'count' => null,
    'importDialog' => null,
    'importOptions' => [],
    'templateUrl' => null,
    'csvUrl' => null,
    'pdfUrl' => null,
])

<div {{ $attributes->class(['data-toolbar']) }}>
    @if($count !== null)
        <span class="data-toolbar-count">{{ $count }}</span>
    @endif
    @if($importDialog)
        <details class="data-toolbar-dropdown">
            <summary>Import <span aria-hidden="true">▾</span></summary>
            <div class="data-toolbar-menu">
                @if(count($importOptions))
                    @foreach($importOptions as $option)
                        <button type="button" aria-label="{{ $option['label'] }}" data-open="{{ $option['dialog'] }}" data-import-mode-option="{{ $option['mode'] }}">{{ $option['label'] }}</button>
                    @endforeach
                @else
                    <button type="button" data-open="{{ $importDialog }}">Import CSV (.csv)</button>
                    <button type="button" data-open="{{ $importDialog }}">Import Excel (.xlsx)</button>
                    @if($templateUrl)
                        <a href="{{ $templateUrl }}">Download Import Template</a>
                    @endif
                @endif
            </div>
        </details>
    @endif
    @if($csvUrl || $pdfUrl)
        <details class="data-toolbar-dropdown">
            <summary>Export <span aria-hidden="true">▾</span></summary>
            <div class="data-toolbar-menu">
                @if($csvUrl)<a href="{{ $csvUrl }}">Export as CSV (.csv)</a>@endif
                @if($pdfUrl)<a href="{{ $pdfUrl }}">Export as PDF (.pdf)</a>@endif
            </div>
        </details>
    @endif
</div>
