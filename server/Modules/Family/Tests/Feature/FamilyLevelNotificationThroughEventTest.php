<?php

namespace Modules\Family\Tests\Feature;

use Modules\Family\Events\FeatureNotificationRequested;
use Modules\Family\Jobs\SendFamilyLevelUpNotification;
use App\Models\OfficialMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Family\Tests\Support\PlantsFamilyTemplates;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The family's own job raises a plain-data event and the feature's listener sends the level-up message, synchronously
 * inside the job.
 */
class FamilyLevelNotificationThroughEventTest extends RegressionTestCase
{
    use PlantsFamilyTemplates;

    protected function setUp(): void
    {
        parent::setUp();
        $this->plantFamilyTemplates();
    }

    private function family(): int
    {
        return DB::table('families')->insertGetId(['name' => 'Eagles', 'user_id' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_the_family_job_raises_the_event_with_plain_data(): void
    {
        Event::fake([FeatureNotificationRequested::class]);

        (new SendFamilyLevelUpNotification(77))->handle();

        Event::assertDispatched(FeatureNotificationRequested::class, fn ($e) => $e->feature === 'families' && $e->kind === 'level-upgrade' && $e->payload === ['family_id' => 77]);
    }

    public function test_with_the_feature_the_same_level_up_message_is_stored(): void
    {
        $id = $this->family();
        $member = $this->makeUser();
        DB::table('family_user')->insert(['user_id' => $member->id, 'family_id' => $id, 'user_type' => 0, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);

        (new SendFamilyLevelUpNotification($id))->handle();

        $this->assertTrue(OfficialMessage::where('user_id', $member->id)->where('title', __('Family level up'))->exists(), 'each member gets the level-up message');
        $this->assertFalse(OfficialMessage::where('user_id', $id)->where('title', __('Family level up'))->exists(), 'nothing is written on the family id as if it were a user');
    }

    public function test_each_member_gets_the_level_up_message_in_his_own_language(): void
    {
        $id = $this->family();
        $english = $this->makeUser(['lan' => 'en']);
        $arabic = $this->makeUser(['lan' => 'ar']);
        foreach ([$english, $arabic] as $member) {
            DB::table('family_user')->insert(['user_id' => $member->id, 'family_id' => $id, 'user_type' => 0, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }

        (new SendFamilyLevelUpNotification($id))->handle();

        $this->assertStringContainsString('Congrats', OfficialMessage::where('user_id', $english->id)->value('content'));
        $this->assertStringContainsString('مبروك', OfficialMessage::where('user_id', $arabic->id)->value('content'));
        $this->assertSame('ترقّت العائلة', OfficialMessage::where('user_id', $arabic->id)->value('title_ar'));
    }

    public function test_without_the_feature_listener_nothing_is_sent_and_nothing_breaks(): void
    {
        $id = $this->family();
        Event::forget(FeatureNotificationRequested::class);
        $before = OfficialMessage::count();

        (new SendFamilyLevelUpNotification($id))->handle();

        $this->assertSame($before, OfficialMessage::count());
    }
}
