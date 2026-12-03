<?php

namespace Modules\Gifts\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use Modules\Gifts\Actions\MoveGroupsGifts;
use Modules\Gifts\Actions\MoveGiftCategory;
use Modules\Gifts\Services\UpdateUserWhenSendGift;
use Modules\VoiceRooms\Gifts\Services\GiftLogService;
use App\Models\Admin;
use Modules\Gifts\Entities\Gift;
use Modules\Gifts\Entities\GiftCategory;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * A gift type must agree with the category it is filed under.
 *
 * `gifts.type` and `gift_categories.type` are two spellings of one fact, paired
 * by GiftCategorySeeder: type 6 into the lucky_gift category and 1/2/3/4/5/7
 * into the six 'normal' ones. Nothing enforced the pairing
 * afterwards, and the admin gift form has no `type` field at all - so every gift
 * the panel creates takes the column default 1, whatever category it was created
 * in.
 *
 * That is not cosmetic. The app picks its send endpoint by CATEGORY, so an
 * ordinary gift filed under the lucky category is posted to the lucky endpoint
 * by the client itself. On a client nine such gifts, created 2026-08-30 08:54-08:59
 * inside gift_category_id 8, took 33,676 draws by 2026-09-04 - their receivers
 * credited the engine cut instead of the gift face value.
 *
 * the lucky round now refuses those ids (2ebfe97). This closes the other end: the
 * panel can no longer mint one. The rule is a derivation and not a refusal
 * because there is no `type` field for an admin to correct - refusing would only
 * make creating a lucky gift from the panel impossible, which is the very thing
 * that client's admin was doing.
 *
 * Every assertion here is about a row that a PANEL path wrote. The numbers 6 and
 * 1 are never assumed to mean anything on their own: the last two tests read
 * what the money paths actually do with them at runtime.
 */
class GiftTypeMatchesItsCategoryTest extends RegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // a fresh install leaves these switches closed and the panel refuses their screens then; these tests are about the open features
        \App\Models\AppFeature::query()->updateOrCreate(['slug' => 'gifts'], ['status' => 1, 'name' => 'gifts']);
        \Illuminate\Support\Facades\Cache::forget('app_feature_status_gifts');
        \App\Models\AppFeature::query()->updateOrCreate(['slug' => 'lucky'], ['status' => 1, 'name' => 'lucky']);
        \Illuminate\Support\Facades\Cache::forget('app_feature_status_lucky');
    }

    // fixtures

    private function category(string $type): GiftCategory
    {
        return GiftCategory::create([
            'type'  => $type,
            'title' => ['en' => 'QA-' . $type . '-' . uniqid()],
            'sort'  => 1,
        ]);
    }

    /** An admin the gift form accepts: the `administrator` role short-circuits can(). */
    private function panelAdmin(): Admin
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => 'qa-gift-type-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'QA-GIFT-TYPE',
            'type'       => 'employee',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('admin_role_users')->insert([
            'role_id'    => $this->adminRoleId('administrator', ['type' => 'admin']),
            'user_id'    => $adminId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Admin::findOrFail($adminId);
    }

    /**
     * Create a gift the way an admin does: POST /admin/gifts/{category}, the same
     * route the create button on a category tab links to. Returns the row that
     * landed, read back from the database and not from the model that wrote it.
     */
    private function createThroughThePanel(GiftCategory $category, array $overrides = []): object
    {
        Storage::fake('admin');

        $before = (int) DB::table('gifts')->max('id');

        $response = $this->actingAs($this->panelAdmin(), 'admin')->post(
            '/admin/gifts/' . $category->id,
            array_merge([
                'name'             => 'QA-PANEL-GIFT',
                'gift_category_id' => (string) $category->id,
                'price'            => '1500',
                'enable'           => 'on',
                'sort'             => '1',
                'image_type'       => 'png',
                'music_gift'       => 'off',
                'img'              => UploadedFile::fake()->image('icon.png'),
                'show_img'         => UploadedFile::fake()->image('anim.png'),
            ], $overrides)
        );

        $row = DB::table('gifts')->where('id', '>', $before)->orderByDesc('id')->first();

        $this->assertNotNull(
            $row,
            'The panel did not create a gift at all (HTTP ' . $response->getStatusCode()
            . '), so nothing here is measuring the type rule. Fix the fixture first.'
        );

        return $row;
    }

    /** Insert a row the way the live ones got there: straight past the model. */
    private function insertRawGift(array $attributes): Gift
    {
        $id = DB::table('gifts')->insertGetId(array_merge([
            'name'       => 'QA-RAW-GIFT',
            'price'      => 100,
            'type'       => 1,
            'enable'     => 1,
            'vip_level'  => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ], $attributes));

        return Gift::findOrFail($id);
    }

    private function typeOf(int $giftId): int
    {
        return (int) DB::table('gifts')->where('id', $giftId)->value('type');
    }

    private function categoryOf(int $giftId): ?int
    {
        $value = DB::table('gifts')->where('id', $giftId)->value('gift_category_id');

        return $value === null ? null : (int) $value;
    }

    // the hole: the panel could mint the mismatch

    /**
     * THE DOOR. The create form has no `type` field, so before this rule every
     * gift an admin made inside the Lucky Gifts tab was an ORDINARY gift wearing
     * a lucky category - which is exactly what that client's nine are.
     *
     * With the rule removed this test fails on the type it reads back: 1.
     */
    public function test_the_panel_cannot_create_an_ordinary_gift_inside_the_lucky_category(): void
    {
        $lucky = $this->category('lucky_gift');

        $row = $this->createThroughThePanel($lucky);

        $this->assertSame(
            (int) $lucky->id,
            (int) $row->gift_category_id,
            'The gift must land in the category the create route named.'
        );
        $this->assertSame(
            6,
            (int) $row->type,
            'A gift created in a lucky category must BE a lucky gift. Type 1 here is the client row.'
        );
        $this->assertSame(
            0,
            DB::table('gifts')->where('gift_category_id', $lucky->id)->where('type', '!=', 6)->count(),
            'No row of any other type may exist inside a lucky category after a panel create.'
        );
    }

    /** There is no vip or cp category kind: the only owned class left is lucky. */
    public function test_only_the_lucky_category_owns_a_gift_type(): void
    {
        $this->assertSame(['lucky_gift' => 6], Gift::TYPE_BY_CATEGORY_TYPE);
    }

    /**
     * And the rule must NOT flatten the ordinary class. 'normal' is a class of
     * types, not one type: hot(2), country(3), moment(4), famous(5) and events(7)
     * all live under a 'normal' category, and two of them are read by type
     * elsewhere - GiftRepository::allAchievementGift() selects type 5 and the
     * achievement grid selects type 7. Rewriting every normal-category gift to 1
     * would empty both screens silently.
     */
    public function test_an_ordinary_category_leaves_the_gift_own_type_alone(): void
    {
        $normal = $this->category('normal');

        foreach ([1, 2, 3, 4, 5, 7] as $type) {
            $gift = Gift::factory()->create([
                'type'             => $type,
                'gift_category_id' => $normal->id,
                'vip_level'        => 0,
            ]);

            $this->assertSame(
                $type,
                $this->typeOf($gift->id),
                "A type {$type} gift filed under an ordinary category must keep its type."
            );
        }
    }

    // the two move actions - the panel paths that never open the form

    /**
     * The per-row move action writes gift_category_id and calls save() without
     * going near the form, and its picker offers EVERY category including the
     * lucky one (unlike the batch action, which excludes lucky). Moving an
     * ordinary gift into the lucky tab is therefore one click, and before this
     * rule it produced the mismatch directly.
     */
    public function test_the_row_move_action_cannot_leave_an_ordinary_gift_in_the_lucky_category(): void
    {
        $lucky = $this->category('lucky_gift');
        $gift  = Gift::factory()->create([
            'type'             => 1,
            'gift_category_id' => $this->category('normal')->id,
            'vip_level'        => 0,
        ]);

        $action = new MoveGiftCategory();
        $action->setRow($gift);
        $action->handle($gift, Request::create('/', 'POST', ['category_id' => $lucky->id]));

        $this->assertSame((int) $lucky->id, $this->categoryOf($gift->id));
        $this->assertSame(6, $this->typeOf($gift->id), 'A gift moved into the lucky tab must become a lucky gift.');
        $this->assertSame(
            0,
            (int) DB::table('gifts')->where('id', $gift->id)->value('enable'),
            'The move still disables the gift, so nothing goes live without a second, deliberate step.'
        );
    }

    /**
     * The reverse, which the BATCH move can produce in one click: a real lucky
     * gift dropped into an ordinary category. Left as type 6 it would not be
     * wrong so much as dead - GiftLogService refuses type 6 on the ordinary path,
     * and the app stops offering it on the lucky one the moment it leaves the
     * lucky tab, because that too is chosen by category.
     *
     * Zero of these exist on any of the five databases today. One click makes one.
     */
    public function test_the_batch_move_cannot_leave_a_lucky_gift_in_an_ordinary_category(): void
    {
        $normal = $this->category('normal');
        $gift   = Gift::factory()->create([
            'type'             => 6,
            'gift_category_id' => $this->category('lucky_gift')->id,
            'vip_level'        => 0,
        ]);

        (new MoveGroupsGifts())->handle(
            new EloquentCollection([$gift]),
            Request::create('/', 'POST', ['category_id' => $normal->id])
        );

        $this->assertSame((int) $normal->id, $this->categoryOf($gift->id));
        $this->assertSame(1, $this->typeOf($gift->id), 'A lucky gift moved out of the lucky tab must stop being one.');
    }

    // what the rule must NOT do

    /**
     * A gift in no category has nothing to agree with, and one exists on all five
     * databases (id 1, Twin Red Hearts, gift_category_id NULL, enabled). It is in
     * no tab the app can render, so it reaches neither endpoint by category. An
     * unconditional rule would retype it the moment anyone touched it.
     */
    public function test_a_gift_with_no_category_is_left_exactly_as_it_is(): void
    {
        $gift = $this->insertRawGift(['type' => 6, 'gift_category_id' => null]);

        $gift->price = 999;
        $gift->save();

        $this->assertSame(6, $this->typeOf($gift->id));
        $this->assertNull($this->categoryOf($gift->id));
    }

    /**
     * The 32 rows that already carry the mismatch are the owner's decision, not
     * this hook's: changing their type changes the receiver's cut and the shape of
     * the client's store. So an edit that does not move the gift or set a type
     * leaves the type alone - an admin fixing a price on a client's gift must not
     * silently convert it to a lucky gift.
     */
    public function test_an_unrelated_edit_does_not_retype_a_row_that_already_carries_the_mismatch(): void
    {
        $lucky = $this->category('lucky_gift');
        $gift  = $this->insertRawGift(['type' => 1, 'gift_category_id' => $lucky->id]);

        $gift->price = 2500;
        $gift->save();

        $this->assertSame(1, $this->typeOf($gift->id), 'A price edit must not rewrite a live gift type.');
        $this->assertSame(2500, (int) DB::table('gifts')->where('id', $gift->id)->value('price'));
    }

    /**
     * And it must not touch vip_level: the level a gift asks for belongs to the gift, in whatever
     * section it sits. The paid-VIP gate (GiftPayment::assertVipAllowed) reads gift->vip_level and never gift->type.
     */
    public function test_the_rule_does_not_touch_vip_level(): void
    {
        $normal = $this->category('normal');
        $gift   = Gift::factory()->create([
            'type'             => 1,
            'gift_category_id' => $normal->id,
            'vip_level'        => 7,
        ]);

        $this->assertSame(1, $this->typeOf($gift->id));
        $this->assertSame(7, (int) DB::table('gifts')->where('id', $gift->id)->value('vip_level'));
    }

    // the numbers are not assumed: what the money paths do with them, at runtime

    /**
     * The ordinary send path refuses a lucky gift (type 6): the lucky engine is the only way to play one. The refusal is the gifts' own "gift not found"
     * line, an Exception the service throws on purpose; any other error (a missing class, a TypeError) is not accepted as the answer.
     */
    #[\PHPUnit\Framework\Attributes\Group('needs:VoiceRooms')]
    public function test_the_ordinary_send_path_refuses_a_lucky_gift_with_the_gift_not_found_line(): void
    {
        // the room send is the rooms' service (Modules\VoiceRooms\Gifts\Services\GiftLogService): the ordinary path this guard reads
        if (! (\Nwidart\Modules\Facades\Module::has('VoiceRooms') && \Nwidart\Modules\Facades\Module::isEnabled('VoiceRooms'))) {
            $this->markTestSkipped('needs the VoiceRooms feature installed: its GiftLogService is the ordinary send path');
        }

        $sender = User::factory()->create(['coin_balance' => 1000]);
        $lucky = Gift::factory()->create(['type' => 6, 'price' => 10, 'vip_level' => 0]);
        $request = Request::create('/', 'POST', ['id' => $lucky->id, 'num' => 1, 'toUid' => (string) $sender->id]);
        $request->setUserResolver(fn () => $sender);

        try {
            app(GiftLogService::class)->sendGift($request, new UpdateUserWhenSendGift());
            $this->fail('The ordinary path accepted a lucky gift instead of refusing it.');
        } catch (\Exception $e) {
            $this->assertSame(\Exception::class, get_class($e), 'the refusal is the service\'s own plain Exception, not another error');
            $this->assertSame(__('gifts::api_responses.giftNotFound'), $e->getMessage());
        }
    }

}
