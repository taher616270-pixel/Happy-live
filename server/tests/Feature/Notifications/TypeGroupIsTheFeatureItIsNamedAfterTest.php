<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Models\AppFeature;
use App\Services\Notifications\NotificationTypes;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Nwidart\Modules\Facades\Module;
use Tests\TestCase;

/**
 * Two features can declare an event on one type (a gateway delivers a held order = a wallet recharge). The type's group on the notifications
 * page is the feature the key is named after, whichever feature's row was installed first.
 */
class TypeGroupIsTheFeatureItIsNamedAfterTest extends TestCase
{
    use DatabaseTransactions;

    private function row(string $slug, string $key, string $type): void
    {
        AppFeature::updateOrCreate(['slug' => $slug], ['name' => $slug, 'status' => 1]);
        Cache::forget('app_feature_status_' . $slug);
        DB::table('notification_templates')->insert(['key' => $key, 'title' => 't', 'body' => 'b', 'feature_slug' => $slug, 'type_key' => $type,
            'audience' => 'user', 'channels' => json_encode(['in_app']), 'variables' => json_encode([]), 'enabled' => 1, 'mandatory' => 0, 'editable' => 1,
            'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_the_type_goes_to_the_feature_it_is_named_after_not_to_the_first_row(): void
    {
        Module::partialMock()->shouldReceive('has')->andReturn(true);
        Module::partialMock()->shouldReceive('isEnabled')->andReturn(true);
        $this->row('qa_gateway', 'qa_gateway.delivered', 'qa_recharge');   // the other feature's row is planted FIRST (lower id)
        $this->row('qa', 'qa.recharge_ok', 'qa_recharge');
        $this->row('qa_gateway', 'qa_gateway.only_mine', 'qa_gateway_only');
        $this->row('qa_b', 'qa_b.x', 'qa_neutral');                        // named after neither: alphabetical, not by id
        $this->row('qa_a', 'qa_a.x', 'qa_neutral');
        NotificationTypes::flush();

        $this->assertSame('qa', NotificationTypes::get('qa_recharge')['group']);
        $this->assertSame('qa_gateway', NotificationTypes::get('qa_gateway_only')['group']);
        $this->assertSame('qa_a', NotificationTypes::get('qa_neutral')['group']);
    }
}
