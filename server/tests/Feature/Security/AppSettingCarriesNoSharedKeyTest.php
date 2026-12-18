<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Http\Resources\AppSettingResource;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * GET user-app-setting used to carry `shared_key` = configs.shared ?? '1234': a default every install shared and every account could read. Nothing compares
 * it (the app writes it into the share wire text and the receiver reads only the id; the chat server accepts any value), so the field is gone, not randomised.
 * The apps put '-' there when the answer has no key.
 */
final class AppSettingCarriesNoSharedKeyTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_app_setting_answer_has_no_shared_key_and_no_1234(): void
    {
        $answer = (new AppSettingResource(User::factory()->make()))->toArray(request());

        $this->assertArrayNotHasKey('shared_key', $answer);
        $this->assertStringNotContainsString('1234', json_encode($answer));
    }
}
