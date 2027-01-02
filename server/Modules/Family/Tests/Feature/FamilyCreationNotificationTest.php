<?php

namespace Modules\Family\Tests\Feature;

use App\Models\Config;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Modules\Family\Entities\Family;
use Modules\Family\Services\FamilyNotifications;
use Modules\Family\Tests\Support\PlantsFamilyTemplates;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * The founder of a family is told the family was created, once, in the creation words; the join-accepted words belong
 * to the members who join later.
 */
class FamilyCreationNotificationTest extends TestCase
{
    use AppliesPanelBans;
    use DatabaseTransactions;
    use PlantsFamilyTemplates;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Queue::fake();
        $this->plantFamilyTemplates();
        // the families routes sit behind the app switch: this test opens it itself (rolled back with the transaction), whatever the database holds
        DB::table('app_features')->where('slug', 'families')->update(['status' => 1]);
        Cache::forget('app_feature_status_families');
        Config::query()->updateOrCreate(['name' => 'family_price'], ['value' => '250']);
        Cache::forget('family_price');
        Cache::forget('all_configs');
    }

    protected function tearDown(): void
    {
        Cache::forget('app_feature_status_families');
        parent::tearDown();
    }

    private function founder(string $lan): User
    {
        $user = $this->appUser();
        DB::table('users')->where('id', $user->id)->update(['coin_balance' => 1000, 'lan' => $lan]);

        return $user->fresh();
    }

    private function create(User $user, string $name): void
    {
        $this->withoutMiddleware([\App\Http\Middleware\CheckLatestToken::class, \App\Http\Middleware\UpdateLastSeen::class]);
        Sanctum::actingAs($user);
        $this->postJson('/api/families/create', ['name' => $name, 'introduce' => 'x', 'notice' => 'y'])->assertSuccessful();
    }

    private function messages(User $user)
    {
        return DB::table('official_messages')->where('user_id', $user->id)->get();
    }

    public function test_creating_a_family_tells_the_founder_once_in_the_creation_words_and_never_the_join_words(): void
    {
        $founder = $this->founder('ar');
        $this->create($founder, 'Matanikh');

        $rows = $this->messages($founder);
        $this->assertCount(1, $rows);
        $this->assertSame('Matanikh', $rows[0]->title);
        $this->assertSame('مبروك! تم إنشاء عائلة Matanikh', $rows[0]->content);
        $join = __('family::api.accept_family', ['name' => 'Matanikh'], 'ar');
        $this->assertStringNotContainsString($join, json_encode($rows[0], JSON_UNESCAPED_UNICODE));
        $this->assertStringNotContainsString('قبول', json_encode($rows[0], JSON_UNESCAPED_UNICODE));
    }

    public function test_the_creation_words_exist_in_english_too(): void
    {
        $founder = $this->founder('en');
        $this->create($founder, 'Eagles');

        $rows = $this->messages($founder);
        $this->assertCount(1, $rows);
        $this->assertSame('Congrats! Family Eagles has been created', $rows[0]->content);
    }

    public function test_a_member_who_joins_later_gets_the_join_words_and_the_founder_nothing_more(): void
    {
        $founder = $this->founder('ar');
        $this->create($founder, 'Matanikh');
        $family = Family::query()->where('user_id', $founder->id)->firstOrFail();
        $member = $this->appUser();
        DB::table('users')->where('id', $member->id)->update(['lan' => 'ar']);

        FamilyNotifications::acceptUserFamily($family, $member->fresh());

        $rows = $this->messages($member);
        $this->assertCount(1, $rows);
        $this->assertSame(FamilyNotifications::MEMBERSHIP, $rows[0]->notification_type);
        $this->assertStringContainsString('تم قبول انضمامك إلى عائلة Matanikh', $rows[0]->content);
        $this->assertCount(1, $this->messages($founder));
    }

    public function test_the_family_texts_are_plain_arabic_without_slang(): void
    {
        App::setLocale('ar');
        foreach (['remove_from_family', 'admin_family', 'accept_family', 'send_Family', 'family_level_up', 'created_family'] as $key) {
            $text = __('family::api.' . $key, ['name' => 'X', 'appName' => 'Y', 'level' => '2'], 'ar');
            $this->assertStringNotContainsString('يلا', $text, $key);
            $this->assertStringNotContainsString('اللمة', $text, $key);
            $this->assertStringNotContainsString('يعنى', $text, $key);
            $this->assertStringNotContainsString('عائله', $text, $key);
            $this->assertDoesNotMatchRegularExpression('/\bالى\b|\bفى\b/u', $text, $key);
        }
    }
}
