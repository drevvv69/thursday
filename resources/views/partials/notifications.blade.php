@extends(auth()->user()->isAdmin() ? 'layouts.admin' : (auth()->user()->isSbMember() ? 'layouts.staff' : 'layouts.citizen'))
@section('title', 'Notifications')
@section('heading', 'Notifications')
@section('lead', auth()->user()->isAdmin() ? 'Actionable approvals and critical system issues.' : 'Account and concern updates.')
@section('crumb', 'Notifications')
@section('content')
<section class="notification-page-card" aria-label="Notifications">
    <header class="notification-page-header">
        @unless(auth()->user()->isAdmin())
            <h1 id="notifications-heading">Notifications</h1>
        @endunless
        <form method="POST" action="{{ route('notifications.read-all') }}">
            @csrf
            <button type="submit" class="notification-page-button notification-page-button-secondary">Mark all as read</button>
        </form>
    </header>

    <form class="notification-page-filters" method="GET" action="{{ route('notifications.index') }}">
        <label for="notification-search">Search
            <input id="notification-search" class="notification-page-control" type="search" name="q" value="{{ $filters['q'] }}" placeholder="Search notifications">
        </label>
        <label for="notification-status">Status
            <select id="notification-status" class="form-select notification-page-control" name="status">
                <option value="">All notifications</option>
                <option value="unread" @selected($filters['status'] === 'unread')>Unread</option>
                <option value="read" @selected($filters['status'] === 'read')>Read</option>
            </select>
        </label>
        <div class="notification-page-filter-actions">
            <button type="submit" class="notification-page-button notification-page-button-primary">Filter</button>
            <a class="notification-page-button notification-page-button-secondary" href="{{ route('notifications.index') }}">Reset</a>
        </div>
    </form>

    <div class="notification-page-list">
        @if($actionableAdminNotifications)
            @forelse($notifications as $notification)
                <article class="notification-page-item {{ $notification['read_at'] ? '' : 'is-unread' }}">
                    <div class="notification-page-copy min-w-0 flex-grow-1">
                        <div class="notification-page-item-heading">
                            <h2>{{ $notification['title'] }}</h2>
                            <span class="notification-page-badge {{ $notification['read_at'] ? '' : 'is-unread' }}">{{ $notification['read_at'] ? 'Resolved' : 'Action needed' }}</span>
                        </div>
                        <p>{{ \App\Models\Notification::formatWaitingDays($notification['message'] ?? null) }}</p>
                        @if($notification['created_at'])
                            <time datetime="{{ $notification['created_at']->toISOString() }}">{{ $notification['created_at']->diffForHumans() }}</time>
                        @endif
                    </div>
                    <div class="notification-page-actions flex-shrink-0">
                        <a class="notification-page-button notification-page-button-secondary" href="{{ !empty($notification['id']) ? route('notifications.open', $notification['id']) : $notification['link'] }}">{{ $notification['action_label'] }}</a>
                    </div>
                </article>
            @empty
                <p class="notification-page-empty">No action is currently required.</p>
            @endforelse
        @else
        @forelse($notifications as $notification)
            @php
                $strikeSeverity = \App\Models\Notification::strikeSeverityFor($notification->type);
            @endphp
            <article class="notification-page-item {{ $notification->read_at ? '' : 'is-unread' }}{{ $strikeSeverity ? ' notification-page-item--'.$strikeSeverity['class'] : '' }}">
                <div class="notification-page-copy min-w-0 flex-grow-1">
                    <div class="notification-page-item-heading">
                        <h2>{{ $notification->title }}</h2>
                        @if($strikeSeverity)
                            <span class="notification-page-strike-badge notification-page-strike-badge--{{ $strikeSeverity['class'] }}">{{ $strikeSeverity['label'] }}</span>
                        @endif
                        @if(! $notification->read_at)
                            <span class="notification-page-badge is-unread">Unread</span>
                        @else
                            <span class="notification-page-badge">Read</span>
                        @endif
                    </div>
                    <p>{{ \App\Models\Notification::formatWaitingDays($notification->message) }}</p>
                    @if($notification->created_at)
                        <time datetime="{{ $notification->created_at->toISOString() }}">{{ $notification->created_at->diffForHumans() }}</time>
                    @endif
                </div>
                @if($notification->link || ! $notification->read_at)
                    <div class="notification-page-actions flex-shrink-0">
                        @if($notification->link)
                            <a class="notification-page-button notification-page-button-secondary" href="{{ route('notifications.open', $notification) }}">Open</a>
                        @endif
                        @if(! $notification->read_at)
                            <form method="POST" action="{{ route('notifications.read', $notification) }}">
                                @csrf
                                <button class="notification-page-button notification-page-button-secondary" type="submit">Mark as read</button>
                            </form>
                        @endif
                    </div>
                @endif
            </article>
        @empty
            <p class="notification-page-empty">No notifications yet.</p>
        @endforelse
        @endif
    </div>

    @if(! $actionableAdminNotifications && $notifications->hasPages())
        <div class="notification-page-pagination">{{ $notifications->links() }}</div>
    @endif
</section>
@endsection
