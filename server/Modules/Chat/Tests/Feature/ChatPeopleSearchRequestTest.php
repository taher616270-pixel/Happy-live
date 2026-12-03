<?php

declare(strict_types=1);

namespace Modules\Chat\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class ChatPeopleSearchRequestTest extends TestCase
{
    use DatabaseTransactions;

    private User $me;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        Cache::flush();
        $this->me = User::factory()->create(['is_logout' => 0, 'name' => 'viewer-' . uniqid()]);
    }

    private function found(string $keywords): array
    {
        Sanctum::actingAs($this->me);
        $json = $this->getJson('api/search?keywords=' . rawurlencode($keywords))->assertOk()->json('data');

        return array_map('intval', array_column($json['user'] ?? [], 'id'));
    }

    public function test_a_stranger_is_found_by_his_number(): void
    {
        $other = User::factory()->create(['name' => 'qa-stranger', 'status' => 1, 'is_logout' => 0]);

        $this->assertContains($other->id, $this->found(\App\Support\Identity\UserNumber::of($other)));
    }

    public function test_a_stranger_is_found_by_a_part_of_the_name_in_another_arabic_spelling(): void
    {
        $other = User::factory()->create(['name' => 'أحمد سميرة', 'status' => 1, 'is_logout' => 0]);

        $this->assertContains($other->id, $this->found('احمد'));
        $this->assertContains($other->id, $this->found('سميره'));
    }

    public function test_nobody_found_answers_an_empty_list_not_an_error(): void
    {
        Sanctum::actingAs($this->me);
        $json = $this->getJson('api/search?keywords=' . rawurlencode('zq-nobody-' . uniqid()))->assertOk()->json('data');

        $this->assertSame([], $json['user']);
    }
}
