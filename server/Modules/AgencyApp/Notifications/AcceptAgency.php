<?php

namespace Modules\AgencyApp\Notifications;

use App\Services\SettingsService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AcceptAgency extends Notification
{
    use Queueable;

    /**
     * Create a new notification instance.
     */
    public function __construct()
    {
        //
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        // White-label: brand from panel settings (same pattern as RefuseAgency).
        // Hardcoded "TIK CHAT" — an ancestor product — leaked here until 08-21.
        $appNameEn = \App\Helpers\CustomNotification::appNameOrBrand('en');
        $appNameAr = \App\Helpers\CustomNotification::appNameOrBrand('ar');

        return (new MailMessage)
            ->subject(__('agency_mail_subject', [], 'ar'))
            ->line(__('The agency was accepted', [], 'ar'))
            ->line(__('agency_mail_thanks', ['app' => $appNameAr], 'ar'))
            ->line(__('agency_mail_best_wishes', [], 'ar'))
            ->salutation($appNameEn . " - " . $appNameAr);
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            //
        ];
    }
}
