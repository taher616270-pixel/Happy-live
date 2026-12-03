<?php

namespace Modules\Events\Tests\Feature;

use App\Admin\Support\PanelSlots;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The coin reasons of the events are written on ledger types of the events: the manifest declares them (`wallet_credit_types`) and every reason
 * the event add-ons register names one of them, never the type another feature owns (`cp` is the CP feature's: the price of the relationship card
 * is debited on it). The reasons belong to the events feature, so a closed events feature leaves none.
 */
class EventCreditReasonsOwnTypeTest extends TestCase
{
    use DatabaseTransactions;

    private const REASONS = ['weekly-cp' => 'weekly_cp', 'charge-event' => 'charge_event', 'weekly-star' => 'weekly_star'];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['EventChargeKing', 'EventWeeklyStar', 'EventWeeklyCp'] as $module) {
            if (! \Nwidart\Modules\Facades\Module::isEnabled($module)) {
                $this->markTestSkipped("{$module} is switched off here");
            }
        }
    }

    public function test_no_event_reason_is_on_the_cp_features_type_and_each_is_on_its_own_event_type(): void
    {
        foreach (self::REASONS as $reason => $type) {
            $slot = PanelSlots::get('wallet.credit_reason', $reason);
            $this->assertNotNull($slot, "{$reason} is registered");
            $this->assertNotSame('cp', $slot['type'], "{$reason} must not be written on the CP type");
            $this->assertSame($type, $slot['type']);
            $this->assertNotSame('', (string) __($slot['title'] ?? ''), "{$reason} has a title key");
        }
    }

    public function test_the_weekly_cp_reason_is_accepted_on_its_own_type_and_the_events_register_no_type_slot(): void
    {
        $this->assertSame('weekly_cp', PanelSlots::get('wallet.credit_reason', 'weekly-cp')['type']);
        $this->assertSame([], PanelSlots::all('wallet.credit_type'), 'wallet 1.13.7 took the type slot away: the manifest declares the types');
    }

    public function test_a_closed_events_feature_leaves_no_reason(): void
    {
        if (! Schema::hasTable('app_features')) {
            $this->markTestSkipped('app_features is missing');
        }
        $before = DB::table('app_features')->where('slug', 'events')->first();
        $row = ['name' => 'Events', 'name_ar' => 'الفعاليات', 'slug' => 'events', 'created_at' => now(), 'updated_at' => now()];
        $before === null ? DB::table('app_features')->insert($row + ['status' => 0]) : DB::table('app_features')->where('slug', 'events')->update(['status' => 0]);
        Cache::forget('app_feature_status_events');

        try {
            foreach (array_keys(self::REASONS) as $reason) {
                $this->assertNull(PanelSlots::get('wallet.credit_reason', $reason), "{$reason} is not offered while the events are closed");
            }
        } finally {
            Cache::forget('app_feature_status_events');
        }
    }
}
