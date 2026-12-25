<?php

namespace Modules\VoiceRooms\Tests\Feature\Regression;

use Modules\Family\Services\FamilyService;
use Modules\VoiceRooms\Domain\Services\MicService;
use Modules\RoomPk\Domain\Services\PkService;
use Modules\VoiceRooms\Domain\Services\RoomExit;
use Modules\VoiceRooms\Domain\Services\RoomPrivateComments;
use Modules\VoiceRooms\Domain\Services\RoomReads;
use Modules\VoiceRooms\Domain\Services\RoomSettingsWriter;
use Modules\VoiceRooms\Exceptions\RoomPermissionDeniedException;
use Modules\Family\Http\Controllers\Api\FamilyController;
use Modules\VoiceRooms\Gifts\Http\Controllers\RoomGiftController;
use Modules\RoomPk\Http\Controllers\Api\V1\PkController;
use Modules\VoiceRooms\Http\Controllers\Api\V1\Room\EnteranceController;
use Modules\VoiceRooms\Http\Controllers\Api\V1\Room\MicrophoneController;
use Modules\VoiceRooms\Http\Controllers\Api\V1\RoomAdminsController;
use Modules\VoiceRooms\Http\Controllers\Api\V1\RoomLifecycleController;
use Modules\VoiceRooms\Http\Controllers\Api\V1\RoomMembersController;
use Modules\VoiceRooms\Http\Controllers\Api\V1\RoomModerationController;
use App\Models\User;
use Modules\VoiceRooms\Repositories\RoomRepoInterface;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Chat\Exceptions\GroupException;
use Modules\Chat\Http\Controllers\ChatReactsController;
use Modules\Chat\Http\Controllers\ChatReportController;
use Modules\ChatGroups\Http\Controllers\GroupController;
use Modules\Chat\Http\Requests\ReactStoreRequest;
use Modules\Chat\Http\Services\ChatReportService;
use Modules\Chat\Http\Services\ReactService;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * No endpoint shows the text of an internal exception (rooms, gifts, PK, family, chat).
 *
 * Every test here drives the REAL controller method and forces the REAL
 * exception path: the controller's constructor-injected service (or repo) is
 * replaced through the container with a mock that throws, the controller is
 * resolved with app() so the mock is actually injected, and the assertion is on
 * the JSON the client would receive. Nothing reads source text.
 *
 * Two exception families are thrown at every site:
 *  - a deliberate refusal (a bare \Exception / the documented safe subclass
 *    with a fixed message) - its own message must STILL reach the client;
 *  - an internal failure (a real QueryException naming a table/column, and a
 *    non-bare RuntimeException) - must NEVER reach the client, and must be
 *    logged.
 *
 * Reviewed and found already safe (no change needed): the two GroupException
 * catch sites (GroupController::guard(), ChatReportController::store()) only
 * catch the type-specific GroupException, whose message is always a deliberate
 * safe string - covered below by proving anything else propagates untouched.
 */
#[Group('needs:Chat')]
#[Group('needs:Family')]
#[Group('needs:Gifts')]
#[Group('needs:LuckyGifts')]
class ModulesExceptionTextIsNotShownTest extends TestCase
{
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;
    use DatabaseTransactions;

    private const SAFE = 'deliberate safe refusal text';
    private const SECRET = 'secret_internal_column';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Chat', 'Family', 'Gifts', 'LuckyGifts');

        $this->user = User::factory()->create(['notification_id' => null]);
        $this->actingAs($this->user);
    }

    private function internalFailures(): array
    {
        return [
            'QueryException' => new QueryException(
                'mysql',
                'select ' . self::SECRET . ' from secret_internal_table where id = ?',
                [1],
                new \PDOException('SQLSTATE[42S22]: Column not found: 1054 Unknown column ' . self::SECRET)
            ),
            'RuntimeException' => new \RuntimeException('internal invariant ' . self::SECRET),
        ];
    }

    private function request(array $data = []): Request
    {
        $request = Request::create('/api/x', 'POST', $data + [
            'user_id' => $this->user->id,
            'owner_id' => $this->user->id,
            'room_id' => 1,
            'pk_id' => 1,
            'family_id' => 1,
            'id' => 1,
            'minutes' => 5,
            'time' => 'day',
            'type' => 'audio',
        ]);
        $request->setUserResolver(fn () => $this->user);
        app()->instance('request', $request);
        $request->setUserResolver(fn () => $this->user);

        return $request;
    }

    private function body(mixed $response): string
    {
        $this->assertInstanceOf(JsonResponse::class, $response);

        return $response->getContent();
    }

    private function assertNoLeak(string $body, string $context): void
    {
        $this->assertStringNotContainsString(self::SECRET, $body, "{$context}: the internal exception text reached the client");
        $this->assertStringNotContainsString('SQLSTATE', $body, "{$context}: SQL error text reached the client");
        $this->assertStringNotContainsString('secret_internal_table', $body, "{$context}: table name reached the client");
        $this->assertStringContainsString(
            json_encode(__('api_responses.something_went_wrong'), JSON_UNESCAPED_UNICODE),
            json_encode(json_decode($body, true), JSON_UNESCAPED_UNICODE),
            "{$context}: expected the generic message"
        );
    }

    /**
     * Drives one site with both exception families.
     *
     * @param  class-string  $controller
     * @param  class-string  $service
     */
    private function exerciseSite(string $controller, string $method, string $service, string $svcMethod, array $data = [], array $extra = [], bool $expectSafeForwarded = true, array $passes = []): void
    {
        $site = class_basename($controller) . '::' . $method;

        if ($expectSafeForwarded) {
            $this->mock($service, function ($m) use ($svcMethod, $passes) {
                foreach ($passes as $pass) {
                    $m->shouldReceive($pass)->andReturnNull();
                }
                $m->shouldReceive($svcMethod)->andThrow(new \Exception(self::SAFE));
            });
            $body = $this->body(app($controller)->$method($this->request($data), ...$extra));
            $this->assertStringContainsString(self::SAFE, $body, "{$site}: a deliberate refusal's own message must still reach the client");
        }

        foreach ($this->internalFailures() as $label => $exception) {
            $this->mock($service, function ($m) use ($svcMethod, $passes, $exception) {
                foreach ($passes as $pass) {
                    $m->shouldReceive($pass)->andReturnNull();
                }
                $m->shouldReceive($svcMethod)->andThrow($exception);
            });
            Log::spy();
            $body = $this->body(app($controller)->$method($this->request($data), ...$extra));
            $this->assertNoLeak($body, "{$site} [{$label}]");
            Log::shouldHaveReceived('error')->atLeast()->once();
        }
    }

    // ---- PK / Microphone: every catch site -----------------------------------

    #[Group('needs:RoomPk')]
    public function test_every_pk_controller_site_forwards_only_deliberate_refusals(): void
    {
        $this->requireFeatures('RoomPk');
        foreach ([
            ['createPK', 'create'],
            ['createPKWithoutStream', 'create'],
            ['closePK', 'closePk'],
            ['closePKWithoutStream', 'closePk'],
            ['hidePk', 'showPkOrHide'],
            ['hidePkWithoutStream', 'showPkOrHide'],
            ['showPK', 'showPkOrHide'],
            ['showPKWithoutStream', 'showPkOrHide'],
        ] as [$method, $svcMethod]) {
            $this->exerciseSite(PkController::class, $method, PkService::class, $svcMethod);
        }
    }

    public function test_every_microphone_controller_site_forwards_only_deliberate_refusals(): void
    {
        foreach ([
            ['upMicrophone2', 'upMic2'],
            ['goMicrophone2', 'goMic2'],
            ['mute_microphone2', 'mic2'],
            ['unmute_microphone2', 'mic2'],
            ['shut_microphone2', 'mic2'],
            ['open_microphone2', 'mic2'],
        ] as [$method, $svcMethod]) {
            $this->exerciseSite(MicrophoneController::class, $method, MicService::class, $svcMethod);
        }
    }

    // ---- Family: every service-backed catch site -----------------------------

    public function test_every_family_controller_site_forwards_only_deliberate_refusals(): void
    {
        foreach ([
            ['ranking', 'ranking', []],
            ['update', 'update', [1]],
            ['destroy', 'delete', [1], [], ['assertCanDelete']],
            ['destroy', 'assertCanDelete', [1]],
            ['join', 'join', []],
            ['req_list', 'requestList', []],
            ['RequestFamilyAction', 'actionRequest', []],
            ['changeFamilyUserType', 'familyUserType', [], ['type' => 1]],
            ['removeUser', 'removeUserFromFamily', []],
            ['getMembersList', 'memberList', []],
        ] as $row) {
            [$method, $svcMethod, $extra] = $row;
            $this->exerciseSite(FamilyController::class, $method, FamilyService::class, $svcMethod, $row[3] ?? [], $extra, passes: $row[4] ?? []);
        }
    }

    // ---- Room ------------------------------------------------------------------

    public function test_room_controller_sites_forward_only_deliberate_refusals(): void
    {
        foreach ([
            [RoomModerationController::class, 'sendPrivateComment', RoomPrivateComments::class, 'privateComment', ['to_user_id' => $this->user->id, 'message' => 'hi'], [$this->user->id]],
            [RoomAdminsController::class, 'getAdmins', RoomReads::class, 'roomAdmins', [], []],
            [RoomMembersController::class, 'quit_room_2', RoomExit::class, 'quiteRoom2', [], []],
            [RoomMembersController::class, 'getRoomUsers', RoomReads::class, 'roomUsers', [], []],
            [RoomAdminsController::class, 'adminOwner', RoomSettingsWriter::class, 'adminOwner', [], []],
        ] as [$controller, $method, $service, $svcMethod, $data, $extra]) {
            $this->exerciseSite($controller, $method, $service, $svcMethod, $data, $extra);
        }
    }

    public function test_family_store_forwards_only_deliberate_refusals(): void
    {
        \App\Models\Config::query()->updateOrCreate(['name' => 'family_price'], ['value' => '100']);
        \Illuminate\Support\Facades\Cache::forget('family_price');
        \Illuminate\Support\Facades\Cache::forget('all_configs');
        $this->user->forceFill(['coin_balance' => 1000000])->save();
        $this->user->refresh();

        $this->exerciseSite(FamilyController::class, 'store', FamilyService::class, 'create');
    }

    public function test_room_store_forwards_only_deliberate_refusals(): void
    {
        $file = \Illuminate\Http\UploadedFile::fake()->image('cover.png', 100, 100);
        $this->mock(RoomReads::class, fn ($m) => $m->shouldReceive('findRoomUserByType')->andThrow(new \Exception(self::SAFE)));
        $request = Request::create('/api/rooms', 'POST', ['type' => 'audio'], [], ['room_cover' => $file]);
        $request->setUserResolver(fn () => $this->user);
        app()->instance('request', $request);
        $request->setUserResolver(fn () => $this->user);
        $this->assertStringContainsString(self::SAFE, $this->body(app(RoomLifecycleController::class)->store($request)), 'a deliberate refusal must still reach the client');

        foreach ($this->internalFailures() as $label => $exception) {
            $this->mock(RoomReads::class, fn ($m) => $m->shouldReceive('findRoomUserByType')->andThrow($exception));
            Log::spy();
            $this->assertNoLeak($this->body(app(RoomLifecycleController::class)->store($request)), "RoomLifecycleController::store [{$label}]");
            Log::shouldHaveReceived('error')->atLeast()->once();
        }
    }

    public function test_room_blacklist_sites_forward_only_deliberate_refusals(): void
    {
        $room = \Modules\VoiceRooms\Entities\Room::create([
            'uid' => $this->user->id,
            'numid' => random_int(100000, 999999),
            'room_name' => 'QA blacklist',
            'room_status' => 1,
            'room_pass' => '',
            'pin' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $target = User::factory()->create(['notification_id' => null]);
        \Modules\VoiceRooms\Entities\RoomVisitor::create(['room_id' => $room->id, 'user_id' => $target->id]);

        $repo = \Modules\VoiceRooms\Repositories\RoomBlacklistRepository::class;
        $data = ['room_id' => $room->id, 'user_id' => $target->id];

        $this->exerciseSite(RoomModerationController::class, 'blackList', $repo, 'getBlacklistedUserIds', $data);
        $this->exerciseSite(RoomModerationController::class, 'addBlock', $repo, 'isBlacklisted', $data);
        $this->exerciseSite(RoomModerationController::class, 'removeBlock', $repo, 'isBlacklisted', $data);
    }

    public function test_room_permission_denied_is_forwarded_but_other_exception_subclasses_are_not(): void
    {
        $this->mock(RoomReads::class, fn ($m) => $m->shouldReceive('roomAdmins')
            ->andThrow(new RoomPermissionDeniedException(self::SAFE)));
        $body = $this->body(app(RoomAdminsController::class)->getAdmins($this->request()));
        $this->assertStringContainsString(self::SAFE, $body, 'RoomPermissionDeniedException is a deliberate refusal');

        $this->mock(RoomReads::class, fn ($m) => $m->shouldReceive('roomAdmins')
            ->andThrow(new \InvalidArgumentException('arbitrary subclass ' . self::SECRET)));
        $body = $this->body(app(RoomAdminsController::class)->getAdmins($this->request()));
        $this->assertStringNotContainsString(self::SECRET, $body, 'only the bare Exception and the dedicated class are safe');
    }

    public function test_entrance_controller_update_keeps_the_exception_out_of_the_data_field(): void
    {
        foreach ($this->internalFailures() as $label => $exception) {
            $this->mock(RoomRepoInterface::class, fn ($m) => $m->shouldReceive('findByType')->andThrow($exception));
            $request = \Modules\VoiceRooms\Http\Requests\EditRoomRequest::create('/api/rooms/1', 'POST', ['type' => 'audio']);
            $request->setUserResolver(fn () => $this->user);
            $response = app(EnteranceController::class)->update($request, 1);

            $body = $this->body($response);
            $this->assertStringNotContainsString(self::SECRET, $body, "EnteranceController::update [{$label}]");
            $this->assertStringNotContainsString('SQLSTATE', $body);
            $this->assertSame(400, $response->getStatusCode());
        }
    }

    // ---- Gifts -----------------------------------------------------------------

    public function test_gift_log_controller_send_gift_forwards_only_known_safe_exception_classes(): void
    {
        $service = \Modules\VoiceRooms\Gifts\Services\GiftLogService::class;
        $data = ['id' => 1, 'toUid' => 2, 'num' => 1, 'room_id' => null]; // the send names its place by target and place_id; a room_id is refused
        DB::table('settings')->updateOrInsert(['key' => 'close_open_gifts'], ['value' => '0']);

        foreach ([new \Exception(self::SAFE), new \Modules\Gifts\Exceptions\GiftNotSendableException(self::SAFE)] as $safe) {
            $this->mock($service, fn ($m) => $m->shouldReceive('sendGift')->andThrow($safe));
            $body = $this->body(app(RoomGiftController::class)->gift_queue_cp($this->request($data), app(\Modules\Gifts\Services\UpdateUserWhenSendGift::class)));
            $this->assertStringContainsString(self::SAFE, $body, class_basename($safe) . ' is a deliberate refusal');
        }

        foreach ($this->internalFailures() as $label => $exception) {
            $this->mock($service, fn ($m) => $m->shouldReceive('sendGift')->andThrow($exception));
            $body = $this->body(app(RoomGiftController::class)->gift_queue_cp($this->request($data), app(\Modules\Gifts\Services\UpdateUserWhenSendGift::class)));
            $this->assertNoLeak($body, "RoomGiftController::gift_queue_cp [{$label}]");
        }
    }

    public function test_gift_log_controller_lucky_gift_forwards_only_invalid_argument_exception(): void
    {
        $engine = \Modules\LuckyGifts\Services\Round\LuckyRoundService::class;
        $data = ['id' => 1, 'toUid' => 2, 'num' => 1, 'nonce' => 'leak-test-nonce'];
        settings()->set('stop_luckyGift', 0);
        // The abuse guard is Redis-backed; Redis is not under test here.
        \Illuminate\Support\Facades\Redis::shouldReceive('ttl')->andReturn(0);
        \Illuminate\Support\Facades\Redis::shouldReceive('eval')->andReturn(1);

        // a send that fails asks for the round this player already played with this key: nothing was played here, so the failure itself is answered
        $fails = fn (\Throwable $e) => function ($m) use ($e) {
            $m->shouldReceive('play')->andThrow($e);
            $m->shouldReceive('stored')->with($this->user->id, 'leak-test-nonce')->andReturnNull();
        };

        $this->mock($engine, $fails(new \InvalidArgumentException(self::SAFE)));
        $body = $this->body(app(\Modules\LuckyGifts\Http\Controllers\Api\LuckyGiftController::class)->sendLuckyGift($this->request($data)));
        $this->assertStringContainsString(self::SAFE, $body, 'the lucky round\'s own InvalidArgumentException is a deliberate refusal');

        foreach ($this->internalFailures() as $label => $exception) {
            $this->mock($engine, $fails($exception));
            $body = $this->body(app(\Modules\LuckyGifts\Http\Controllers\Api\LuckyGiftController::class)->sendLuckyGift($this->request($data)));
            $this->assertNoLeak($body, "LuckyGiftController::sendLuckyGift [{$label}]");
        }
    }

    // ---- Chat ------------------------------------------------------------------

    public function test_chat_reacts_controller_store_hides_internal_failures(): void
    {
        foreach ($this->internalFailures() as $label => $exception) {
            $this->mock(ReactService::class, fn ($m) => $m->shouldReceive('handleReact')->andThrow($exception));
            $request = ReactStoreRequest::create('/api/chat/react', 'POST', ['message_id' => 1, 'react' => 'like']);
            $request->setUserResolver(fn () => $this->user);
            $response = app(ChatReactsController::class)->store($request);

            $body = $this->body($response);
            $this->assertStringNotContainsString(self::SECRET, $body, "ChatReactsController::store [{$label}]");
            $this->assertSame(500, $response->getStatusCode());
        }
    }

    /** the groups' controller moved to the chat groups add-on (Modules/ChatGroups) */
    #[Group('needs:ChatGroups')]
    public function test_group_exception_is_forwarded_with_its_status_and_anything_else_is_not_swallowed(): void
    {
        $this->requireFeatures('ChatGroups');
        $controller = app(GroupController::class);
        $guard = new \ReflectionMethod($controller, 'guard');
        $guard->setAccessible(true);

        $forbidden = $guard->invoke($controller, fn () => throw GroupException::forbidden(self::SAFE));
        $this->assertSame(403, $forbidden->getStatusCode());
        $this->assertStringContainsString(self::SAFE, $forbidden->getContent());

        foreach ($this->internalFailures() as $label => $exception) {
            try {
                $guard->invoke($controller, fn () => throw $exception);
                $this->fail("GroupController::guard() answered a {$label} instead of letting it propagate");
            } catch (\Throwable $caught) {
                $this->assertSame($exception, $caught);
            }
        }
    }

    public function test_chat_report_controller_forwards_group_exception_only(): void
    {
        $data = [
            'target_type' => \Modules\Chat\Entities\ChatReport::TARGET_TYPES[0],
            'target_id' => 1,
            'reason' => \Modules\Chat\Entities\ChatReport::REASONS[0],
        ];

        $this->mock(ChatReportService::class, fn ($m) => $m->shouldReceive('report')->andThrow(GroupException::notFound(self::SAFE)));
        $response = app(ChatReportController::class)->store($this->request($data));
        $this->assertSame(404, $response->getStatusCode());
        $this->assertStringContainsString(self::SAFE, $response->getContent());

        foreach ($this->internalFailures() as $label => $exception) {
            $this->mock(ChatReportService::class, fn ($m) => $m->shouldReceive('report')->andThrow($exception));
            try {
                app(ChatReportController::class)->store($this->request($data));
                $this->fail("ChatReportController::store answered a {$label} instead of letting it propagate");
            } catch (\Throwable $caught) {
                $this->assertSame($exception, $caught);
            }
        }
    }
}
