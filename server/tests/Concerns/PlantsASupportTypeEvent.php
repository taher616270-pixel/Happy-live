<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Models\NotificationTemplate;
use App\Services\Notifications\NotificationTemplates;
use App\Services\Notifications\NotificationTypes;

/**
 * The base sends no support ticket and has no `support` type: these notification tests need one ordinary, switchable user event and one
 * staff event, so they plant what the customer-service add-on declares (slots.notification_types) as rows of the base group.
 */
trait PlantsASupportTypeEvent
{
    private function plantSupportEvents(): void
    {
        $text = ['en' => ['title' => 'Request closed', 'body' => 'Your support request was closed. If you still have a problem, open a new one.'],
            'ar' => ['title' => 'تم إغلاق الطلب', 'body' => 'تم إغلاق طلب الدعم الخاص بك. لو لسه عندك مشكلة افتح طلب جديد.']];
        NotificationTemplates::plant([
            'ticket_closed' => ['audience' => 'user', 'channels' => ['in_app'], 'variables' => ['app'], 'enabled' => true, 'mandatory' => false, 'editable' => true,
                'type' => 'support', 'message_type' => null, 'email_default' => true, 'texts' => $text],
            'admin_ticket_new' => ['audience' => 'admin', 'channels' => ['panel'], 'variables' => ['name', 'excerpt'], 'enabled' => true, 'mandatory' => false, 'editable' => false,
                'type' => null, 'message_type' => null, 'panel_type' => 'new_ticket', 'texts' => ['en' => ['title' => 'New support request', 'body' => 'New request from {name}: {excerpt}']]],
        ], null);
        NotificationTemplate::query()->where('key', 'admin_ticket_new')->update(['panel_type' => 'new_ticket']);
        NotificationTypes::flush();
        $translator = app('translator');
        __('notification_types.support');                  // loads the JSON group of the locale
        $property = new \ReflectionProperty($translator, 'loaded');
        foreach (['en' => ['Support replies', 'Answers to your support requests'], 'ar' => ['الدعم الفني', 'ردود على طلبات الدعم بتاعتك']] as $locale => [$label, $description]) {
            $translator->load('*', '*', $locale);
            $loaded = $property->getValue($translator);
            $loaded['*']['*'][$locale]['notification_types.support'] = $label;
            $loaded['*']['*'][$locale]['notification_types.support.description'] = $description;
            $property->setValue($translator, $loaded);
        }
        NotificationTypes::register('support', 'notification_types.support', NotificationTypes::BASE_GROUP, true, true);
    }
}
