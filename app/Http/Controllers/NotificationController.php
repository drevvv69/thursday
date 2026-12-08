<?php

namespace App\Http\Controllers;

use App\Models\Notification;
use App\Services\AdminActionableNotifications;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request, AdminActionableNotifications $adminNotifications)
    {
        $q = trim((string) $request->query('q'));
        $status = $request->query('status');

        if ($request->user()->isAdmin()) {
            $notifications = $adminNotifications->forAdmin($request->user())
                ->filter(function (array $notification) use ($q, $status) {
                    $matchesText = $q === ''
                        || stripos($notification['title'], $q) !== false
                        || stripos($notification['message'], $q) !== false;
                    $matchesStatus = $status === 'unread'
                        ? $notification['read_at'] === null
                        : ($status === 'read' ? $notification['read_at'] !== null : true);

                    return $matchesText && $matchesStatus;
                })
                ->values();

            return view('partials.notifications', [
                'notifications' => $notifications,
                'filters' => ['q' => $q, 'status' => $status],
                'actionableAdminNotifications' => true,
            ]);
        }

        $query = Notification::where('user_id', $request->user()->id)
            ->when($q !== '', fn ($where) => $where->where(function ($text) use ($q) {
                $like='%'.$q.'%';
                $text->where('title','like',$like)->orWhere('message','like',$like);
            }))
            ->when($status === 'unread', fn ($where) => $where->whereNull('read_at'))
            ->when($status === 'read', fn ($where) => $where->whereNotNull('read_at'))
            ->latest();
        $notifications = $query->paginate(20);

        return view('partials.notifications', [
            'notifications' => $notifications,
            'filters' => ['q' => $q, 'status' => $status],
            'actionableAdminNotifications' => false,
        ]);
    }

    public function markRead(Request $request, Notification $notification)
    {
        abort_unless($notification->user_id === $request->user()->id, 403);
        $notification->forceFill(['read_at' => now()])->save();

        return back()->with('status', 'Notification marked as read.');
    }

    public function open(Request $request, Notification $notification)
    {
        abort_unless($notification->user_id === $request->user()->id, 403);
        $notification->forceFill(['read_at' => $notification->read_at ?: now()])->save();

        if (! $notification->link) {
            return redirect()->route('notifications.index');
        }

        $target = parse_url($notification->link);
        if ($target === false) {
            return redirect()->route('notifications.index');
        }

        if (
            isset($target['host'])
            && strtolower($target['host']) !== strtolower($request->getHost())
        ) {
            return redirect()->route('notifications.index');
        }

        $path = $target['path'] ?? '';
        if (! str_starts_with($path, '/') || str_starts_with($path, '//')) {
            return redirect()->route('notifications.index');
        }

        $destination = $path
            .(isset($target['query']) ? '?'.$target['query'] : '')
            .(isset($target['fragment']) ? '#'.$target['fragment'] : '');

        return redirect()->to($destination);
    }

    public function markAllRead(Request $request)
    {
        Notification::where('user_id', $request->user()->id)->whereNull('read_at')
            ->update(['read_at' => now()]);

        return back()->with('status', 'All notifications marked as read.');
    }
}
