<?php

namespace App\Http\Controllers\Dashboard\Notification;

use App\Http\Controllers\Controller;
use App\Models\AdminNotification;
use Encore\Admin\Layout\Content;
use Illuminate\Http\Request;

class AdminNotificationController extends Controller
{
    /** the signed-in staff member: what they switched off (My notification settings) is left out of the bell */
    private function adminId(): int
    {
        return (int) \Encore\Admin\Facades\Admin::user()?->id;
    }

    public function count()
    {
        $count = AdminNotification::where('is_read', false)->visibleTo($this->adminId())->count();
        return response()->json(['count' => $count]);
    }

    public function list()
    {
        $notifications = AdminNotification::visibleTo($this->adminId())->latest()->limit(20)->get();

        return view('admin.notifications.list', compact('notifications'));
    }

    /** one notification on its own page: opening it marks it read; a notification that carries a link gets a button to it */
    public function show($id, Content $content)
    {
        $notification = AdminNotification::addressedTo($this->adminId())->findOrFail($id);
        if (! $notification->is_read) {
            $notification->update(['is_read' => true, 'read_at' => now()]);
        }

        $data = is_array($notification->data) ? $notification->data : (json_decode((string) $notification->data, true) ?: []);
        $link = null;
        if (! empty($data['preview_url']) && ($target = \App\Admin\Support\AdminNotificationLinks::tryFrom($data['preview_url']))) {
            try {
                $link = $target->url($data);
            } catch (\Throwable) {
            }
        }
        $params = array_merge([
            'name' => $data['requested_by'] ?? __('Unknown'),
            'id' => $data['requested_by_id'] ?? 0,
        ], is_array($data['translation_params'] ?? null) ? $data['translation_params'] : []);

        return $content->title(__('Notification'))->body(view('admin.notifications.show', [
            'notification' => $notification,
            'title' => __((string) $notification->title) ?: (string) $notification->title,
            'message' => __((string) $notification->message, $params),
            'link' => $link,
        ]));
    }

    public function markAsRead($id)
    {
        $notification = AdminNotification::addressedTo($this->adminId())->findOrFail($id);
        $notification->update(['is_read' => true, 'read_at' => now()]);
        return response()->json(['success' => true]);
    }
    public function markAllRead()
    {
        AdminNotification::unreadNotifications()->visibleTo($this->adminId())
            ->update(['read_at' => now(), 'is_read' => true]);

        return response()->json(['status' => true, 'message' => __('All notifications were marked as read')]);
    }
}
