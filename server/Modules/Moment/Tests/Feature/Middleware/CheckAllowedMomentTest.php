<?php

namespace Modules\Moment\Tests\Feature\Middleware;

use App\Models\Setting;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#22.
 *
 * Closing the Moment feature answered with its own ad-hoc 403: a hardcoded
 * Arabic string, no `data` key, and no translation. Every other closed feature
 * (AppFeatureEnable on the api and panel routes, FeatureRouteGuard on the api
 * group) answers with ONE contract -- 403, success=false,
 * message=__('This feature has not been activated for you'), data=null -- and
 * the app displays that message for a 403 (NetworkExceptions::handleResponse
 * maps 403 to BadRequest(message)). The moment gate was the one that looked
 * like nothing else, so its refusal got filed as an RBAC denial.
 */
class CheckAllowedMomentTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        Route::middleware('moment.allowed')->group(function () {
            Route::get('/api/qa-moment-gate/probe', fn () => response()->json(['ok' => true]));
            Route::get('/qa-moment-gate/panel', fn () => response('ok'));
        });
    }

    private function momentStatus(string $value): void
    {
        Setting::updateOrCreate(['key' => 'moment_status'], ['value' => $value]);
        Cache::forget('moment_status');
    }

    private function disabledFeatureBody(): array
    {
        return [
            'success' => false,
            'message' => __('This feature has not been activated for you'),
            'data'    => null,
        ];
    }

    public function test_open_feature_passes_through(): void
    {
        $this->momentStatus('1');

        $this->getJson('/api/qa-moment-gate/probe')->assertOk()->assertJson(['ok' => true]);
        $this->get('/qa-moment-gate/panel')->assertOk();
    }

    public function test_closed_feature_on_the_api_answers_the_shared_disabled_feature_contract(): void
    {
        $this->momentStatus('0');

        $this->getJson('/api/qa-moment-gate/probe')
            ->assertStatus(403)
            ->assertJson($this->disabledFeatureBody());
    }

    public function test_closed_feature_on_a_panel_ajax_request_answers_the_same_contract(): void
    {
        $this->momentStatus('0');

        $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson('/qa-moment-gate/panel')
            ->assertStatus(403)
            ->assertJson($this->disabledFeatureBody());
    }

    public function test_closed_feature_on_a_panel_page_says_the_feature_is_off_not_permission_denied(): void
    {
        $this->momentStatus('0');

        $response = $this->get('/qa-moment-gate/panel')->assertStatus(403);

        $this->assertSame(
            __('This feature has not been activated for you'),
            $response->exception?->getMessage()
        );
        $this->assertNotSame(__('admin.deny'), $response->exception?->getMessage());
    }
}
