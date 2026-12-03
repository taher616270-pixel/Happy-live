<?php

namespace Modules\Profile\Tests\Feature\Social\Api;

use App\Models\User;
use App\Support\UserPayload;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * B0 of the inventory split (the bag and the worn items become a feature of their own): the worn-item and privilege parts of the
 * user payload, as the app receives them, for a user who wears every kind of item, one whose packs have expired and one who owns
 * nothing - on the four endpoints that carry the user card. The golden (Modules/Profile/Tests/Fixtures/worn-items-golden.json) is what the base
 * answered BEFORE any read of packs/wares moved out of it; every conversion batch has to leave it byte for byte the same.
 * Regenerate on purpose with WORN_ITEMS_GOLDEN_WRITE=1.
 *
 * Only the keys of the worn/privilege parts are compared (the rest of the card is covered elsewhere); ware ids are replaced by a
 * stable name because the ids differ from run to run.
 */
class WornItemsPayloadGoldenTest extends TestCase
{
    use \Modules\Profile\Tests\Support\RequiresFeatures;
    use DatabaseTransactions;
    use \Modules\Vip\Tests\Support\GrantsBehaviourByVip;

    private const GOLDEN = __DIR__ . '/../../../Fixtures/worn-items-golden.json';

    private const KEYS = [
        'frame', 'frame_id', 'frame_type', 'intro', 'intro_type', 'intro_id', 'bubble', 'bubble_id', 'wabble_id',
        'has_color_name', 'colored_name', 'anonymous', 'country_hidden', 'last_active_hidden', 'visit_hidden',
        'profile_frame', 'profile_frame_id', 'has_anti_ban', 'online',
    ];

    /** @var array<int,string> ware id => stable name */
    private array $wareNames = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Mall', 'Vip');
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        Cache::flush();
    }

    private function ware(string $name, int $type, array $extra = []): int
    {
        $id = DB::table('wares')->insertGetId(array_merge([
            'name' => 'QA-B0-' . $name . '-' . uniqid(), 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => $type, 'get_type' => 1,
            'price' => 1, 'expire' => 0, 'num' => 1, 'img1' => $name . '-1.png', 'img2' => $name . '-2.png', 'show_img' => $name . '-show.png',
            'created_at' => now(), 'updated_at' => now(),
        ], $extra));
        $this->wareNames[$id] = $name;

        return $id;
    }

    private function pack(int $user, int $type, int $ware, bool $expired): void
    {
        // #1309 phase 3: a behaviour privilege is held through a running (or, for the expired scenario, ended) VIP carrying it
        if (in_array($type, \Modules\Mall\Enums\WareType::behaviourTypes(), true)) {
            $this->grantBehaviourByVip($user, [$type], [18 => '#ff0000'], $expired ? time() - 86400 : null);
        }
        DB::table('packs')->insert([
            'user_id' => $user, 'type' => $type, 'get_type' => 1, 'target_id' => $ware, 'num' => 1, 'days' => 30,
            'expire' => $expired ? time() - 86400 : 0, 'is_used' => 1, 'using' => 1, 'use_num' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @return array{0:User,1:array<string,int>} the user and the wares it wears */
    private function wearer(string $scenario): array
    {
        $frame = $this->ware('frame', 4, ['image_type' => 'svga']);
        $bubble = $this->ware('bubble', 5);
        $intro = $this->ware('intro', 6, ['image_type' => 'mp4']);
        $color = $this->ware('color', 18, ['color' => '#ff0000']);
        $flagWare = $this->ware('flag', 13);
        $wabble = $this->ware('wabble', 12);
        $micWave = $this->ware('micwave', 7);

        $user = User::factory()->create(['is_logout' => 0, 'dress_1' => $frame, 'dress_2' => $bubble, 'dress_3' => $intro, 'online' => 1, 'last_seen_at' => now()]);
        if (str_starts_with($scenario, 'only_')) {
            // one privilege alone: a flag read from the wrong pack type cannot hide behind the others being on too
            $type = (int) substr($scenario, 5);
            $this->pack($user->id, $type, match ($type) { 12 => $wabble, 7 => $micWave, 18 => $color, default => $flagWare }, false);
        } elseif ($scenario !== 'none') {
            $expired = $scenario === 'expired';
            $this->pack($user->id, 4, $frame, $expired);
            $this->pack($user->id, 5, $bubble, $expired);
            $this->pack($user->id, 6, $intro, $expired);
            $this->pack($user->id, 18, $color, $expired);
            $this->pack($user->id, 12, $wabble, $expired);
            $this->pack($user->id, 7, $micWave, $expired);
            foreach ([13, 15, 16, 17, 19, 20] as $privilege) {
                $this->pack($user->id, $privilege, $flagWare, $expired);
            }
        }

        return [$user, ['frame' => $frame, 'bubble' => $bubble, 'intro' => $intro, 'color' => $color]];
    }

    /** @return array<string,mixed> */
    private function picked(array $card): array
    {
        $picked = [];
        foreach (self::KEYS as $key) {
            if (array_key_exists($key, $card)) {
                $picked[$key] = $this->stable($key, $card[$key]);
            }
        }
        foreach (['vip_img', 'colored_name'] as $key) {
            if (isset($card['vip']) && is_array($card['vip']) && array_key_exists($key, $card['vip'])) {
                $picked['vip.' . $key] = $card['vip'][$key];
            }
        }
        ksort($picked);

        return $picked;
    }

    private function stable(string $key, mixed $value): mixed
    {
        // only the *_id keys carry a ware id; it is replaced by the name this test gave the ware, on any database (empty or not)
        if (str_ends_with($key, '_id') && is_scalar($value) && ctype_digit((string) $value) && isset($this->wareNames[(int) $value])) {
            return '{ware:' . $this->wareNames[(int) $value] . '}';
        }

        return $value;
    }

    /** @return array<string,array<string,array<string,mixed>>> */
    private function observe(): array
    {
        $endpoints = [
            'my-data' => ['api/my-data', true],
            'users/{id}' => ['api/users/%d', false],
            'users/v2/{id}' => ['api/users/v2/%d', false],
            'users/data' => ['api/users/data?id=%d', false],
        ];

        $all = [];
        foreach (['wearing', 'expired', 'none', 'only_13', 'only_15', 'only_16', 'only_17', 'only_18', 'only_19', 'only_20', 'only_12', 'only_7'] as $scenario) {
            [$target] = $this->wearer($scenario);
            $viewer = User::factory()->create(['is_logout' => 0]);
            $short = (new \App\Http\Resources\Api\V1\ShortUserResource(User::find($target->id)))->resolve();
            $all[$scenario]['ShortUserResource (worn_pack)'] = $this->picked($short);
            // resources that are not behind a plain endpoint here: built directly on a user with the relations their lists load
            foreach ([
                'UserRelationsResource' => \Modules\Profile\Social\Http\Resources\UserRelationsResource::class,
                'UserVisitorResource' => \Modules\Profile\Social\Http\Resources\UserVisitorResource::class,
                'UserResourceSerche' => \App\Http\Resources\Api\V1\UserResourceSerche::class,
            ] as $name => $class) {
                $loaded = User::with(['followPacks', 'ware', 'packs.ware'])->find($target->id);
                $all[$scenario][$name] = $this->picked((new $class($loaded))->resolve(request()));
            }
            // the account switcher's frame: a private helper of the controller, read through reflection on a user with its packs loaded
            $switcher = new \Modules\SwitchAccount\Http\Controllers\SwitchAccountController();
            $getFrame = new \ReflectionMethod($switcher, 'getFrame');
            $getFrame->setAccessible(true);
            $all[$scenario]['SwitchAccountController::getFrame'] = ['frame' => $getFrame->invoke($switcher, User::with('packs.ware')->find($target->id))];
            foreach ($endpoints as $label => [$uri, $own]) {
                Cache::flush();
                Sanctum::actingAs($own ? $target : $viewer);
                $url = $own ? $uri : sprintf($uri, $target->id);
                $card = $this->getJson($url)->assertOk()->json('data');
                $all[$scenario][$label] = $this->picked($card);
            }
        }

        return $all;
    }

    public function test_the_worn_and_privilege_parts_of_the_user_payload_are_unchanged(): void
    {
        $observed = $this->observe();

        if (getenv('WORN_ITEMS_GOLDEN_WRITE')) {
            file_put_contents(self::GOLDEN, json_encode($observed, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
        }

        $golden = json_decode((string) file_get_contents(self::GOLDEN), true);
        $this->assertSame($golden, json_decode(json_encode($observed), true));
    }

    public function test_a_server_without_the_inventory_parts_answers_the_empty_look_for_the_same_wearer(): void
    {
        [$target] = $this->wearer('wearing');
        $viewer = User::factory()->create(['is_logout' => 0]);
        Sanctum::actingAs($viewer);

        UserPayload::flush();
        try {
            Cache::flush();
            $card = $this->getJson('api/users/' . $target->id)->assertOk()->json('data');
        } finally {
            UserPayload::flush();
        }

        foreach (['frame' => '', 'frame_id' => '0', 'intro' => '', 'intro_type' => '', 'intro_id' => '', 'bubble' => '', 'bubble_id' => ''] as $key => $empty) {
            $this->assertSame($empty, $card[$key], $key . ' without the feature');
        }
        $this->assertSame(['vip_img' => '', 'colored_name' => ''], array_intersect_key($card['vip'], ['vip_img' => 1, 'colored_name' => 1]));
    }
}
