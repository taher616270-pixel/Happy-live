<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Support\UserPayload;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * GET api/users/{id} used to ask the installed features for what to add to a visited user's page (UserPayload screen `user_show`); the chat was the only one
 * that answered (a conversation id and an unread count, two queries on every visit) and nothing in the app reads them, so it stopped. The base stops asking:
 * a screen nobody answers is a call that costs and returns nothing, and one that would quietly start answering for whoever registers on it.
 */
final class VisitedUserPageAsksNoFeatureForExtrasTest extends TestCase
{
    use AppliesPanelBans;
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        // the registry is static: take this test's own entry out so the next test in the process does not see it
        $extras = new \ReflectionProperty(UserPayload::class, 'extras');
        $all = $extras->getValue();
        unset($all['user_show']['vu_probe']);
        $extras->setValue(null, $all);
        parent::tearDown();
    }

    public function test_a_visited_users_page_carries_what_the_user_resource_says_and_nothing_a_feature_adds_on_the_old_screen(): void
    {
        Cache::flush();
        UserPayload::extend('user_show', 'vu_probe', fn () => ['vu_probe_key' => 'asked']);
        [$me, $other] = [$this->appUser(), $this->appUser()];
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        Sanctum::actingAs($me);

        $response = $this->getJson('api/users/' . $other->id);

        $response->assertOk();
        $this->assertSame($other->id, (int) $response->json('data.id'), 'the page is the visited user\'s');
        $this->assertArrayNotHasKey('vu_probe_key', (array) $response->json('data'), 'nobody is asked for extras on this page');
    }

    public function test_no_code_of_the_base_names_the_screen_any_more(): void
    {
        $hits = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('app'), \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->getExtension() === 'php' && str_contains((string) file_get_contents($file->getPathname()), "'user_show'")) {
                $hits[] = substr(str_replace('\\', '/', $file->getPathname()), strlen(str_replace('\\', '/', base_path())) + 1);
            }
        }

        $this->assertSame([], $hits, 'a screen the base asks about must have a feature that answers it');
    }
}
