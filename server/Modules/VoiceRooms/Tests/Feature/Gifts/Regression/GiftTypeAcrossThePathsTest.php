<?php

namespace Modules\VoiceRooms\Tests\Feature\Gifts\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use Modules\Gifts\Actions\MoveGroupsGifts;
use Modules\Gifts\Actions\MoveGiftCategory;
use Modules\Gifts\Services\UpdateUserWhenSendGift;
use Modules\VoiceRooms\Gifts\Services\GiftLogService;
use App\Models\Admin;
use Modules\Gifts\Entities\Gift;
use Modules\Gifts\Entities\GiftCategory;
use App\Models\User;
use Modules\LuckyGifts\Services\Round\LuckyRoundService;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * A gift type must agree with the category it is filed under.
 *
 * `gifts.type` and `gift_categories.type` are two spellings of one fact, paired
 * by GiftCategorySeeder: type 6 into the lucky_gift category, 9 into vip, 10
 * into cp, 1/2/3/4/5/7 into the six 'normal' ones. Nothing enforced the pairing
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
class GiftTypeAcrossThePathsTest extends RegressionTestCase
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




    // the two move actions - the panel paths that never open the form



    // what the rule must NOT do




    // the numbers are not assumed: what the money paths do with them, at runtime

    /** The refusal the ordinary path answers a lucky id with, read by causing it. */
    private function ordinaryPathAnswerFor(int $giftId, User $sender): string
    {
        $request = Request::create('/', 'POST', [
            'id'    => $giftId,
            'num'   => 1,
            'toUid' => (string) $sender->id,
        ]);
        $request->setUserResolver(fn () => $sender);

        try {
            app(GiftLogService::class)->sendGift($request, new UpdateUserWhenSendGift());
        } catch (\Throwable $e) {
            return $e->getMessage();
        }

        $this->fail('The ordinary path accepted the send instead of refusing it.');
    }

    /** The answer the lucky engine gives, read the same way. */
    private function luckyPathAnswerFor(int $giftId, User $sender, User $receiver): string
    {
        try {
            app(LuckyRoundService::class)->play(
                ['id' => $giftId, 'num' => 1, 'count' => 1, 'toUid' => (string) $receiver->id, 'place_id' => 0],
                $sender
            );
        } catch (\Throwable $e) {
            return $e->getMessage();
        }

        $this->fail('The lucky engine accepted the send instead of refusing it.');
    }

    /**
     * The point of the whole rule, end to end and without assuming what 6 means:
     * the gift the PANEL creates in the lucky category is the one the LUCKY engine
     * accepts, and the one the ORDINARY path refuses. Before the rule the same
     * panel action produced the opposite of both.
     *
     * Read at runtime by making each path answer, so a renamed constant or a
     * changed guard number cannot leave this passing while the product is broken.
     */
    public function test_what_the_panel_creates_in_the_lucky_category_is_what_the_lucky_engine_accepts(): void
    {
        $sender   = $this->makeUser(['coin_balance' => 100000]);
        $receiver = $this->makeUser();

        $created = $this->createThroughThePanel($this->category('lucky_gift'));

        $refusedByType = $this->luckyPathAnswerFor(
            (int) Gift::factory()->create(['type' => 1, 'vip_level' => 0, 'price' => 100])->id,
            $sender,
            $receiver
        );

        $this->assertNotSame(
            $refusedByType,
            $this->luckyPathAnswerFor((int) $created->id, $sender, $receiver),
            'The lucky engine must let the panel-created lucky gift past its type check.'
        );

        $this->assertSame(
            $this->ordinaryPathAnswerFor((int) $created->id, $sender),
            $refusedByType,
            'And the ordinary path must refuse it, with the refusal the two paths share.'
        );

        $this->assertSame(
            100000,
            (int) DB::table('users')->where('id', $sender->id)->value('coin_balance'),
            'Nothing here charged the sender.'
        );
    }

    /**
     * The mirror: what the panel creates in an ORDINARY category is refused by the
     * lucky engine. Same request, same fixtures, only the category the gift was
     * created in differs - so the difference in the answer is the category, and
     * nothing else in either path.
     */
    public function test_what_the_panel_creates_in_an_ordinary_category_is_refused_by_the_lucky_engine(): void
    {
        $sender   = $this->makeUser(['coin_balance' => 100000]);
        $receiver = $this->makeUser();

        $ordinary = $this->createThroughThePanel($this->category('normal'));
        $lucky    = $this->createThroughThePanel($this->category('lucky_gift'));

        $this->assertNotSame(
            $this->luckyPathAnswerFor((int) $ordinary->id, $sender, $receiver),
            $this->luckyPathAnswerFor((int) $lucky->id, $sender, $receiver),
            'Two gifts made by the same form in different tabs must get different answers from the draw engine.'
        );
        $this->assertSame(100000, (int) DB::table('users')->where('id', $sender->id)->value('coin_balance'));
    }
}
