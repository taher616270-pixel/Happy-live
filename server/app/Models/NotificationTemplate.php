<?php

namespace App\Models;

use App\Models\Concerns\TranslatableContent;
use Illuminate\Database\Eloquent\Model;

/**
 * One notification the app can send: the key it is sent by, who receives it, on which channels, and its text. `title` and `body`
 * hold the text in the DEFAULT language (one box in the form); the other languages come from the translation system
 * (App\Support\I18n\Translated). A base row has feature_slug null; a feature plants its own rows from slots.notification_types
 * and they go when the feature goes.
 *
 * @property string $key
 * @property string $audience user|admin
 * @property string|null $feature_slug
 */
class NotificationTemplate extends Model
{
    use TranslatableContent;

    public const AUDIENCE_USER = 'user';

    public const AUDIENCE_ADMIN = 'admin';

    protected $table = 'notification_templates';

    protected $guarded = [];

    /** the two switches of the edit screen, read from `channels` */
    protected $appends = ['channel_in_app', 'channel_email'];

    protected $casts = [
        'enabled' => 'boolean',
        'mandatory' => 'boolean',
        'editable' => 'boolean',
        'sort' => 'integer',
    ];

    protected static function booted(): void
    {
        // a mandatory template of the base (the mail every account gets about itself) is never removed; a feature's rows go with the feature
        static::deleting(fn (self $template) => ! ($template->mandatory && $template->feature_slug === null));
    }

    protected function translatableFields(): array
    {
        return [
            'title' => ['max_length' => 120], 'body' => ['max_length' => 500],
            'email_subject' => ['max_length' => 190], 'email_header' => ['max_length' => 190], 'email_body' => ['max_length' => 5000],
        ];
    }

    /** @return list<string> */
    public function channelList(): array
    {
        return \App\Services\Notifications\NotificationTemplates::normalizeChannels(
            array_values(array_filter(array_map('trim', explode(',', (string) $this->channels)))),
            (string) $this->audience,
        );
    }

    /** the stored list as written (the screen edits it): no folding of push, no implied email */
    public function storedChannels(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) $this->channels))));
    }

    /** a user event that reaches the inbox or the mailbox has the two switches; a dialog or a staff event is shown as text */
    public function hasSwitches(): bool
    {
        return $this->audience === self::AUDIENCE_USER && ! in_array('dialog', $this->storedChannels(), true);
    }

    /** the email tab of the edit screen exists only for an event that can be emailed: a user event that is not a dialog */
    public function hasEmailText(): bool
    {
        return $this->hasSwitches();
    }

    /** the `channels` string with the two user channels set; the other entries (dialog, panel) stay where they were */
    public function channelsWith(bool $inApp, bool $email): string
    {
        $others = array_values(array_diff($this->storedChannels(), ['in_app', 'email', 'push']));

        return implode(',', array_merge($inApp ? ['in_app'] : [], $email ? ['email'] : [], $others));
    }

    public function getChannelInAppAttribute(): bool
    {
        return in_array('in_app', $this->channelList(), true);
    }

    public function getChannelEmailAttribute(): bool
    {
        return in_array('email', $this->channelList(), true);
    }

    /** @return list<string> the {variables} this text may use */
    public function variableList(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) $this->variables))));
    }
}
