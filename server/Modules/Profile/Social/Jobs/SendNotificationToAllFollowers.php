<?php

namespace Modules\Profile\Social\Jobs;

use App\Models\User;
use App\Services\Notifications\Notifier;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendNotificationToAllFollowers implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Tell everyone who follows $userId something he did. The feature that has the news names the push: $type is the `messageType` the app
     * reads, $bodies the text per language (`ar`, `en`; `:name` is replaced with his name). No type or no text, nothing is sent.
     *
     * @param  array<string, string>  $bodies
     */
    public function __construct(private int $userId, private string $type = '', private array $bodies = [])
    {
    }

    public function handle(): void
    {
        try {
            $owner = User::query()
                ->with(['profile:id,user_id,avatar'])
                ->select('id', 'name')
                ->find($this->userId);

            if (!$owner) {
                return;
            }

            if ($this->type === '' || ($this->bodies['en'] ?? $this->bodies['ar'] ?? '') === '') {
                return;
            }

            // the people who follow him
            $followers = app(\Modules\Profile\Social\Services\EloquentSocialGraph::class)->followersOf((int) $owner->id)
                ->where('users.is_logout', 0)
                ->select('users.id')
                ->get();

            $ids = $followers->pluck('id')->map(fn ($id) => (int) $id)->all();
            $name = (string) $owner->name;
            $bodies = $this->bodies;
            // the text of each reader in his own language (`ar` or `en`, the other one when his is not given); `:name` is the person who has the news
            $text = fn (string $language): string => str_replace(':name', $name, $bodies[$language] ?? $bodies['en'] ?? $bodies['ar'] ?? '');
            $icon = \App\Support\Avatar::of($owner) ?? '';
            $data = [
                'image' => getDriverUrl().'/'.$icon,
                'owner_id' => $owner->id,
                'name' => $name,
            ];

            // push only (this news is not kept in the inbox): the event profile.followers_news carries the type, the switch and the template
            foreach (array_chunk($ids, 100) as $chunk) {
                Notifier::sendSafely('profile.followers_news', $chunk, ['text' => $text], [
                    'channels' => ['push'],
                    'messageType' => $this->type,
                    'icon' => $icon,
                    'data' => $data,
                ]);
            }
        } catch (\Throwable $e) {
            \Log::warning('SendNotificationToAllFollowers failed: ' . $e->getMessage());
        }
    }
}
