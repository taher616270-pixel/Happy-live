<?php

namespace Modules\Family\Tests\Feature;

use App\Models\NotificationTemplate;
use App\Models\User;
use App\Services\Notifications\NotificationTemplates;
use App\Services\Notifications\NotificationTypes;
use Illuminate\Support\Facades\DB;
use Modules\Family\Entities\Family;
use Modules\Family\Services\FamilyNotifications;
use Modules\Family\Tests\Support\PlantsFamilyTemplates;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The families' notifications are templates of the feature (shown and editable in the notification templates screen), their type names
 * and descriptions are translated (not the raw notification_types.* key) and the reports permission has a translated name.
 */
class FamilyNotificationTemplatesTest extends RegressionTestCase
{
    use PlantsFamilyTemplates;

    private const EVENTS = ['families.created', 'families.request_accepted', 'families.request_refused', 'families.member_removed', 'families.deleted', 'families.made_admin', 'families.join_request', 'families.level_up'];

    public function test_the_manifest_declares_a_valid_template_for_every_event_the_feature_sends(): void
    {
        $manifest = json_decode((string) file_get_contents(base_path('Modules/Family/feature.json')), true);
        [$definitions, $problems] = NotificationTemplates::parseSlot($manifest['slots']['notification_types'], 'families');

        $this->assertSame([], $problems);
        $this->assertEqualsCanonicalizing(self::EVENTS, array_keys($definitions));
        foreach ($definitions as $key => $def) {
            $this->assertTrue(isset($def['texts']['ar']), "{$key} has no Arabic text");
            $this->assertContains($def['type'], [FamilyNotifications::MEMBERSHIP, FamilyNotifications::JOIN_REQUEST, FamilyNotifications::LEVEL_UP], $key);
        }
    }

    public function test_after_the_install_every_event_is_a_row_of_the_templates_table_the_admin_can_edit(): void
    {
        $this->plantFamilyTemplates();

        $rows = NotificationTemplate::query()->whereIn('key', self::EVENTS)->get();
        $this->assertCount(count(self::EVENTS), $rows);
        foreach ($rows as $row) {
            $this->assertSame('families', $row->feature_slug, $row->key);
            $this->assertTrue((bool) $row->editable, $row->key);
        }
    }

    public function test_a_send_goes_through_the_template_so_the_admins_words_win(): void
    {
        $this->plantFamilyTemplates();
        NotificationTemplate::query()->where('key', 'families.member_removed')->update(['body' => 'Bye from {family}']);
        $owner = $this->makeUser(['lan' => 'en']);
        $member = $this->makeUser(['lan' => 'en']);
        $id = DB::table('families')->insertGetId(['name' => 'QA-TPL-FAM', 'user_id' => $owner->id, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);

        FamilyNotifications::removeFamilyUser(Family::query()->findOrFail($id), $member);

        $row = DB::table('official_messages')->where('user_id', $member->id)->first();
        $this->assertSame('Bye from QA-TPL-FAM', $row->content);
        $this->assertSame(FamilyNotifications::MEMBERSHIP, $row->notification_type);
    }

    public function test_the_type_names_and_descriptions_are_translated_in_arabic_and_english(): void
    {
        foreach ([FamilyNotifications::MEMBERSHIP, FamilyNotifications::JOIN_REQUEST, FamilyNotifications::LEVEL_UP] as $type) {
            $label = 'notification_types.' . str_replace('.', '_', $type);
            foreach (['en', 'ar'] as $locale) {
                foreach ([$label, $label . '.description'] as $key) {
                    $text = __($key, [], $locale);
                    $this->assertNotSame($key, $text, "{$key} ({$locale}) is shown raw");
                    $this->assertNotSame('', trim($text));
                }
            }
            $this->assertSame($label, NotificationTypes::get($type)['label'] ?? null);
        }
    }

    public function test_the_reports_permission_has_a_translated_name(): void
    {
        $manifest = json_decode((string) file_get_contents(base_path('Modules/Family/feature.json')), true);
        $permission = collect($manifest['slots']['panel_permissions'])->firstWhere('key', 'families.browse-reports');

        $this->assertSame('families::feature.permissions.browse_reports', $permission['name']);
        $this->assertNotSame($permission['name'], __($permission['name'], [], 'en'));
        $this->assertNotSame($permission['name'], __($permission['name'], [], 'ar'));
        [$en, $ar] = \App\Support\I18n\OneTranslatedName::pair($permission['name']);
        $this->assertNotSame($en, $ar);
    }

    public function test_the_accepted_request_carries_the_family_id_for_the_app_to_open_it(): void
    {
        $this->plantFamilyTemplates();
        $owner = $this->makeUser(['lan' => 'en']);
        $member = $this->makeUser(['lan' => 'en']);
        $id = DB::table('families')->insertGetId(['name' => 'QA-ACC-FAM', 'user_id' => $owner->id, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);

        FamilyNotifications::acceptUserFamily(Family::query()->findOrFail($id), $member);

        $row = DB::table('official_messages')->where('user_id', $member->id)->first();
        $this->assertSame($id, json_decode((string) $row->data, true)['family_id']);
    }

    public function test_the_join_request_names_the_asker_as_sender_and_carries_the_family_id(): void
    {
        $this->plantFamilyTemplates();
        $owner = $this->makeUser(['lan' => 'en']);
        $asker = $this->makeUser(['lan' => 'en']);
        $id = DB::table('families')->insertGetId(['name' => 'QA-REQ-FAM', 'user_id' => $owner->id, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);

        FamilyNotifications::requestJoinFamily(Family::query()->findOrFail($id), $asker);

        $row = DB::table('official_messages')->where('user_id', $owner->id)->first();
        $this->assertSame($asker->id, (int) $row->from_user_id);
        $this->assertSame($id, json_decode((string) $row->data, true)['family_id']);
    }

    public function test_the_level_up_text_shows_the_number_of_the_level_reached(): void
    {
        $this->plantFamilyTemplates();
        $before = (int) DB::table('family_levels')->count();
        $top = (int) DB::table('family_levels')->max('exp');
        $now = now();
        DB::table('family_levels')->insert(['name' => 'qa-l-a', 'exp' => $top + 1, 'members' => 1, 'admins' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $reached = (int) DB::table('family_levels')->insertGetId(['name' => 'qa-l-b', 'exp' => $top + 2, 'members' => 1, 'admins' => 1, 'created_at' => $now, 'updated_at' => $now]);
        \Cache::forget('family_levels_all');
        $member = $this->makeUser(['lan' => 'en']);
        $id = DB::table('families')->insertGetId(['name' => 'QA-LVL-FAM', 'user_id' => $member->id, 'status' => 1, 'current_level_id' => $reached, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('family_user')->insert(['user_id' => $member->id, 'family_id' => $id, 'user_type' => 0, 'status' => 1, 'created_at' => $now, 'updated_at' => $now]);

        FamilyNotifications::familyLevelUpgrade($id);

        $this->assertSame('Congrats! your family QA-LVL-FAM level up to ' . ($before + 2), DB::table('official_messages')->where('user_id', $member->id)->value('content'));
    }
}
