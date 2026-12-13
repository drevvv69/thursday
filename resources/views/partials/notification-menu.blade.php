@php
    $notificationUser = auth()->user();
    if ($notificationUser->isAdmin()) {
        $recentNotifications = app(\App\Services\AdminActionableNotifications::class)->forAdmin($notificationUser);
        $unreadNotifications = $recentNotifications->filter(fn ($notification) => $notification['read_at'] === null)->count();
    } else {
        $unreadNotifications = $notificationUser->notifications()->whereNull('read_at')->count();
        $recentNotifications = $notificationUser->notifications()->latest()->limit(7)->get()->map(fn ($notification) => [
            'id' => $notification->id,
            'title' => $notification->title,
            'message' => $notification->message,
            'created_at' => $notification->created_at,
            'read_at' => $notification->read_at,
            'link' => $notification->link,
            'type' => $notification->type,
            'action_label' => $notification->link ? 'Open notification' : 'View full notification',
        ]);
    }
@endphp
<details class="notification-menu-wrap">
  <summary class="notification-bell" aria-label="Open notifications">
    <svg class="bell-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
      <path fill="currentColor" d="M12 22a2 2 0 0 0 2-2h-4a2 2 0 0 0 2 2Zm6-6v-5a6 6 0 0 0-5-5.91V4a1 1 0 0 0-2 0v1.09A6 6 0 0 0 6 11v5l-2 2v1h16v-1l-2-2Z"/>
    </svg>
    @if($unreadNotifications)<span class="notification-count">{{ $unreadNotifications > 99 ? '99+' : $unreadNotifications }}</span>@endif
  </summary>
  <section class="notification-panel" aria-label="Recent notifications">
    <div class="notification-panel-heading">
      <h2>Notifications</h2>
      @if($unreadNotifications > 0)
        <form method="POST" action="{{ route('notifications.read-all') }}">
          @csrf
          <button type="submit">Mark all as read</button>
        </form>
      @endif
    </div>
    <div class="notification-list">
      @forelse($recentNotifications as $notification)
        @php($strikeSeverity = \App\Models\Notification::strikeSeverityFor($notification['type'] ?? null))
        <article class="notification-item {{ $notification['read_at'] ? '' : 'unread' }}{{ $strikeSeverity ? ' notification-item--'.$strikeSeverity['class'] : '' }}">
          <div class="notification-item-copy min-w-0 flex-grow-1">
            @if($strikeSeverity)<span class="notification-strike-badge notification-strike-badge--{{ $strikeSeverity['class'] }}">{{ $strikeSeverity['label'] }}</span>@endif
            @if(! $notification['read_at'])
              <span class="notification-unread-indicator"><span aria-hidden="true"></span>{{ $notificationUser->isAdmin() ? 'Action needed' : 'Unread' }}</span>
            @endif
            <strong>{{ $notification['title'] }}</strong>
            @if($notification['message'])<p class="line-clamp-3">{{ \App\Models\Notification::formatWaitingDays($notification['message']) }}</p>@endif
            <time datetime="{{ $notification['created_at']->toISOString() }}">{{ $notification['created_at']->diffForHumans() }}</time>
          </div>
          <a class="notification-item-action flex-shrink-0" href="{{ !empty($notification['id']) ? route('notifications.open', $notification['id']) : ($notification['link'] ?: route('notifications.index')) }}">{{ $notification['action_label'] }}</a>
        </article>
      @empty
        <p class="notification-empty">{{ $notificationUser->isAdmin() ? 'No actions or critical issues right now.' : 'No notifications yet.' }}</p>
      @endforelse
    </div>
    <a class="notification-see-all" href="{{ route('notifications.index') }}">See all</a>
  </section>
</details>
