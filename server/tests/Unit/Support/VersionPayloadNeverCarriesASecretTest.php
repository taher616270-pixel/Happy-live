<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Support\VersionPayload;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * POST api/config/app-check answers everyone, signed in or not, with every key a feature registered in VersionPayload. The voice rooms registered
 * `utd_stream_app_key` (and the same key inside `voice_rooms`), so any caller on the internet read it. The base now refuses a secret-looking key at
 * register and drops one inside an answer; a feature older than the rule keeps booting (the registration is ignored, not an exception).
 */
class VersionPayloadNeverCarriesASecretTest extends TestCase
{
    private mixed $parts;

    private mixed $taken;

    private mixed $warned;

    protected function setUp(): void
    {
        parent::setUp();
        $this->parts = $this->prop('parts')->getValue();
        $this->taken = $this->prop('taken')->getValue();
        $this->warned = $this->prop('warned')->getValue();
        VersionPayload::flush();
    }

    protected function tearDown(): void
    {
        $this->prop('parts')->setValue(null, $this->parts);
        $this->prop('taken')->setValue(null, $this->taken);
        $this->prop('warned')->setValue(null, $this->warned);
        parent::tearDown();
    }

    private function prop(string $name): \ReflectionProperty
    {
        $p = new \ReflectionProperty(VersionPayload::class, $name);
        $p->setAccessible(true);

        return $p;
    }

    public function test_a_secret_named_key_is_not_registered_and_boot_does_not_throw(): void
    {
        foreach (['utd_stream_app_key', 'payment_secret', 'api_token', 'db_password', 'server_key', 'google.client_secret'] as $key) {
            VersionPayload::register($key, 'voice_rooms', fn (): string => 'LEAK');
            $this->assertArrayNotHasKey($key, VersionPayload::registered(), $key);
        }
        $this->assertStringNotContainsString('LEAK', json_encode(VersionPayload::all()));
    }

    public function test_a_secret_named_key_inside_an_answer_is_dropped_at_any_depth(): void
    {
        VersionPayload::register('voice_rooms', 'voice_rooms', fn (): array => [
            'utd_stream_app_id' => 'id1',
            'utd_stream_app_key' => 'LEAK',
            'inner' => ['utd_stream_host' => 'h', 'callback_secret' => 'LEAK', 'list' => [['server_key' => 'LEAK', 'ok' => 1]]],
        ]);

        $all = VersionPayload::all();

        $this->assertSame(['utd_stream_app_id' => 'id1', 'inner' => ['utd_stream_host' => 'h', 'list' => [['ok' => 1]]]], $all['voice_rooms']);
        $this->assertSame($all['voice_rooms'], VersionPayload::value('voice_rooms'));
        $this->assertStringNotContainsString('LEAK', json_encode(VersionPayload::nested()));
    }

    public function test_a_secret_inside_a_dotted_key_answer_is_dropped_by_nested(): void
    {
        VersionPayload::register('cache_update.x', 'some_feature', fn (): array => [
            'utd_stream_app_key' => 'LEAK',
            'client_secret' => 'LEAK',
            'deep' => ['apiSecret' => 'LEAK', 'ok' => true],
            'fresh' => true,
        ], public: true);

        $this->assertSame(['cache_update' => ['x' => ['deep' => ['ok' => true], 'fresh' => true]]], VersionPayload::nested());
    }

    /** @return array<string,array{string}> */
    public static function secretNames(): array
    {
        $names = [
            'clientSecret', 'apiSecret', 'authToken', 'accessToken', 'secretKey', 'sharedKey', 'api-key', 'client-secret', 'refresh-token',
            'APIKey', 'apiKey', 'privateKey', 'serverKey', 'signingKey', 'accessKey', 'appKey', 'shared_key', 'secret_key', 'sharedkey',
            'utd_stream_app_key', 'Password', 'dbPassword', 'credentials', 'google.clientSecret', 'bearer_token',
            'sign', 'app_sign', 'appSign', 'zegoAppSign', 'signature', 'webhook_signature', 'salt', 'password_salt', 'hmac', 'hmac_secret',
            'auth_key', 'authKey', 'license_key', 'licenseKey', 'encryption_key', 'encryptionKey',
        ];

        return array_combine($names, array_map(fn (string $n): array => [$n], $names));
    }

    #[DataProvider('secretNames')]
    public function test_a_secret_name_in_any_case_style_is_refused_and_dropped(string $name): void
    {
        $this->assertTrue(VersionPayload::isSecretName($name), $name);

        VersionPayload::register('zz_holder', 'some_feature', fn (): array => [$name => 'LEAK', 'keep' => 1], public: true);
        $this->assertSame(['keep' => 1], VersionPayload::value('zz_holder'));
    }

    /** @return array<string,array{string}> */
    public static function publicNames(): array
    {
        $names = [
            'utd_stream_app_id', 'utd_stream_host', 'is_games_active', 'room_modes', 'themes_version', 'active_mode', 'host_agency_status',
            'default_room_background', 'keyboard_height', 'monkey_mode', 'is_show_host_levels', 'zego_feature', 'mic_images', 'room_background_upload',
            'limit_chat_message', 'charisma_badge', 'gift_combo', 'lucky_gift', 'badges_agency', 'mall_types', 'audio_room_enabled', 'appId', 'hostName',
            'cache_update.emoji', 'cache_update.room_boom_videos', 'is_share_with_friends', 'tokenless', 'keyframe', 'sharedFolder', 'secretary',
            'sign_in_methods', 'signed_in', 'design', 'assignee', 'resign_date', 'salty_mode', 'signup_enabled',
        ];

        return array_combine($names, array_map(fn (string $n): array => [$n], $names));
    }

    #[DataProvider('publicNames')]
    public function test_an_ordinary_name_is_not_taken_for_a_secret(string $name): void
    {
        $this->assertFalse(VersionPayload::isSecretName($name), $name);
    }

    public function test_a_key_that_was_not_announced_is_not_sent_whatever_its_name(): void
    {
        VersionPayload::register('foo', 'some_feature', fn (): string => 'LEAK');
        VersionPayload::register('cache_update.foo', 'some_feature', fn (): string => 'LEAK');
        VersionPayload::register('bar', 'some_feature', fn (): string => 'shown', public: true);
        VersionPayload::register('cache_update.bar', 'some_feature', fn (): string => 'shown', public: true);

        $this->assertSame(['bar' => 'shown'], VersionPayload::all());
        $this->assertSame(['cache_update' => ['bar' => 'shown']], VersionPayload::nested());
        $this->assertSame('dflt', VersionPayload::value('foo', 'dflt'));
        $this->assertSame('shown', VersionPayload::value('bar', 'dflt'));
        $this->assertArrayHasKey('foo', VersionPayload::registered());
    }

    public function test_the_keys_the_features_answered_before_the_rule_still_go_out_unannounced(): void
    {
        foreach (VersionPayload::LEGACY_PUBLIC_KEYS as $key) {
            VersionPayload::register($key, 'old_feature', fn (): string => 'v');
        }

        $out = VersionPayload::all();
        foreach (VersionPayload::nested() as $parent => $children) {
            foreach ($children as $child => $v) {
                $out[$parent . '.' . $child] = $v;
            }
        }
        $this->assertCount(37, VersionPayload::LEGACY_PUBLIC_KEYS);
        $this->assertEqualsCanonicalizing(VersionPayload::LEGACY_PUBLIC_KEYS, array_keys($out));
        $this->assertNotContains('utd_stream_app_key', VersionPayload::LEGACY_PUBLIC_KEYS);
    }

    public function test_flags_and_ordinary_names_are_untouched(): void
    {
        foreach (['is_games_active', 'room_modes', 'themes_version', 'active_mode', 'host_agency_status', 'default_room_background', 'keyboard_height', 'monkey_mode'] as $key) {
            $this->assertFalse(VersionPayload::isSecretName($key), $key);
        }
        $this->assertTrue(VersionPayload::isSecretName('Utd_Stream_App_Key'));
        $this->assertTrue(VersionPayload::isSecretName('token'));
    }

    public function test_every_key_the_base_itself_registers_is_public(): void
    {
        foreach (array_keys($this->parts) as $key) {
            $this->assertFalse(VersionPayload::isSecretName($key), $key);
        }
    }
}
