{{-- Audit trail and history: permanently retained events with filtered CSV and PDF exports. --}}
@extends('layouts.admin')
@section('title', 'Audit trail & history')
@section('heading', 'Audit trail & history')
@section('crumb', 'Audit trail & history')
@section('lead', 'A clear record of changes across your workspace.')

@section('content')
@php($auditRoleLabels = collect(config('admin.roles'))->map(fn ($role) => $role['label'])->all())
@if($errors->any())
    <div class="flash err" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif
<div class="tabs page-tabs">
    <a href="{{ route('admin.audit.index', request()->except('tab', 'page') + ['tab' => 'audit']) }}" class="{{ $tab === 'audit' ? 'active' : '' }}">Audit trail</a>
    <a href="{{ route('admin.audit.index', request()->except('tab', 'page') + ['tab' => 'history']) }}" class="{{ $tab === 'history' ? 'active' : '' }}">History</a>
</div>

<x-admin.table-card
    :title="$tab === 'audit' ? 'Audit trail' : 'History'"
    :subtitle="$tab === 'audit'
        ? 'System-wide security and administrative activity.'
        : 'Concern and ordinance lifecycle events, with other workspace activity.'"
>
    <x-slot:actions>
        <x-data-toolbar
            :count="$logs->total().' events'"
            :csv-url="route('admin.audit.export.csv', request()->except('page') + ['tab' => $tab])"
            :excel-url="route('admin.audit.export.excel', request()->except('page') + ['tab' => $tab])"
            :pdf-url="route('admin.audit.export', request()->except('page') + ['tab' => $tab])"
        />
    </x-slot:actions>
    <x-slot:filters>
        <form class="admin-filter-bar audit-filters" method="GET" action="{{ route('admin.audit.index') }}" data-date-range-filter>
            <input type="hidden" name="tab" value="{{ $tab }}">
            <label class="admin-filter-field admin-filter-search" for="audit-search">Search events or details
                <input id="audit-search" type="search" name="q" value="{{ $filters['q'] }}" placeholder="Search event or detail">
            </label>
            <label class="admin-filter-field" for="audit-user">User
                <input id="audit-user" type="search" name="user" value="{{ $filters['user'] }}" placeholder="Filter by user">
            </label>
            <label class="admin-filter-field" for="audit-range">Time range
                <select id="audit-range" name="range">
                    <option value="all" @selected($filters['range'] === 'all')>All time</option>
                    <option value="today" @selected($filters['range'] === 'today')>Today</option>
                    <option value="7d" @selected($filters['range'] === '7d')>Last 7 days</option>
                    <option value="30d" @selected($filters['range'] === '30d')>Last 30 days</option>
                    <option value="custom" @selected($filters['range'] === 'custom')>Custom range</option>
                </select>
            </label>
            <label class="admin-filter-field admin-date-field" for="audit-start">Start date
                <input id="audit-start" type="date" name="start_date" value="{{ $filters['start_date'] }}">
            </label>
            <label class="admin-filter-field admin-date-field" for="audit-end">End date
                <input id="audit-end" type="date" name="end_date" value="{{ $filters['end_date'] }}">
            </label>
            <div class="admin-filter-actions">
                <button type="submit" class="btn primary">Filter</button>
                <a class="btn admin-filter-reset" href="{{ route('admin.audit.index', ['tab' => $tab]) }}">Reset</a>
            </div>
        </form>
    </x-slot:filters>
    {{-- One row per event: what happened, who did it, when --}}
    <div class="audit-table-wrap">
        <table class="table responsive-table audit-table" data-sortable>
            <caption>{{ $tab === 'audit' ? 'Audit trail events' : 'Workspace history events' }}</caption>
            <colgroup>
                <col class="audit-event-column">
                <col class="audit-user-column">
                <col class="audit-target-column">
                <col class="audit-time-column">
            </colgroup>
            <thead><tr><th scope="col" data-sort-type="text">Event</th><th scope="col" data-sort-type="text">User</th><th scope="col" data-sort-type="text">Target</th><th scope="col" data-sort-type="date">Time</th></tr></thead>
            <tbody>
            @forelse($logs as $log)
                <tr>
                    <td data-label="Event"><div class="value-sm">{{ $log->event }}</div></td>
                    <td data-label="User">{{ $log->actor_name }}</td>
                    <td data-label="Target">
                        @if($log->event === 'SB committee assignment updated' && $log->detail)
                            @php($committeeDetails = explode(' · ', $log->detail, 2))
                            {{ $committeeDetails[0] }}
                            @if(isset($committeeDetails[1]))
                                <details name="audit-target-change" class="audit-target-change">
                                    <summary><span>View change</span><span>Hide change</span></summary>
                                    <span>{{ $committeeDetails[1] }}</span>
                                </details>
                            @endif
                        @else
                            @if($log->detail)
                                @foreach(explode(' · ', $log->detail) as $detailPart)
                                    @if($loop->first === false)<span aria-hidden="true"> · </span>@endif
                                    @if(array_key_exists($detailPart, $auditRoleLabels))
                                        <span class="tag">{{ $auditRoleLabels[$detailPart] }}</span>
                                    @else
                                        {{ $detailPart }}
                                    @endif
                                @endforeach
                            @else
                                —
                            @endif
                        @endif
                    </td>
                    <td data-label="Time" data-sort="{{ $log->created_at->toIso8601String() }}" class="muted">{{ $log->when_label }}</td>
                </tr>
            @empty
                <tr><td colspan="4" class="muted empty">No events match these filters.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <x-slot:footer>
        <span>
            @if($logs->hasPages())
                Showing {{ $logs->firstItem() }}–{{ $logs->lastItem() }} of {{ $logs->total() }} events
            @else
                Showing all {{ $logs->total() }} {{ \Illuminate\Support\Str::plural('event', $logs->total()) }}
            @endif
        </span>
        @if($logs->hasPages())
            <span class="pager">
                @if($logs->onFirstPage())<span>Previous</span>@else<a href="{{ $logs->previousPageUrl() }}">Previous</a>@endif
                @if($logs->hasMorePages())<a href="{{ $logs->nextPageUrl() }}">Next</a>@else<span>Next</span>@endif
            </span>
        @endif
    </x-slot:footer>
</x-admin.table-card>
@endsection
