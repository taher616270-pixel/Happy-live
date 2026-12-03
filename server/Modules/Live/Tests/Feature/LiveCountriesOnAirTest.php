<?php

declare(strict_types=1);

namespace Modules\Live\Tests\Feature;

use App\Models\AppFeature;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Live\Models\LiveStream;
use Tests\TestCase;

/**
 * The home's "Global" list: the countries that have a stream on air now (the host's country) and how many, most first. A country whose only stream is
 * over (or not broadcasting yet), a host with no country, and a country that has no stream are not in it; what it costs does not grow with the streams.
 */
final class LiveCountriesOnAirTest extends TestCase
{
    use DatabaseTransactions;

    private const COUNTRY_A = 7771;

    private const COUNTRY_B = 7772;

    private const COUNTRY_C = 7773;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        AppFeature::query()->updateOrCreate(['slug' => 'live'], ['status' => 1, 'name' => 'live']);
        Cache::forget('app_feature_status_live');
        Sanctum::actingAs(User::factory()->create());
    }

    private function stream(?int $country, array $extra = []): LiveStream
    {
        $owner = User::factory()->create(['country_id' => $country]);

        return LiveStream::query()->create(array_merge([
            'owner_id' => $owner->id, 'title' => 'QA ' . uniqid(), 'status' => 1, 'is_live' => true, 'is_broadcasting' => true,
        ], $extra));
    }

    /** @return array<int,int> country id => streams, only the countries of this test */
    private function mine(): array
    {
        $rows = $this->getJson('/api/live/streams/countries')->assertOk()->json('data');
        $out = [];
        foreach ($rows as $row) {
            if (in_array($row['country_id'], [self::COUNTRY_A, self::COUNTRY_B, self::COUNTRY_C], true)) {
                $out[$row['country_id']] = $row['streams'];
            }
        }

        return $out;
    }

    public function test_each_country_with_streams_on_air_is_listed_with_its_count_most_first(): void
    {
        $this->stream(self::COUNTRY_A);
        $this->stream(self::COUNTRY_B);
        $this->stream(self::COUNTRY_B);

        $this->assertSame([self::COUNTRY_B => 2, self::COUNTRY_A => 1], $this->mine());
    }

    public function test_a_stream_that_is_over_or_not_broadcasting_does_not_count_and_its_country_goes_when_it_has_no_other(): void
    {
        $this->stream(self::COUNTRY_A, ['is_live' => false]);
        $this->stream(self::COUNTRY_B, ['is_broadcasting' => false]);
        $this->stream(self::COUNTRY_C, ['status' => 0]);
        $this->stream(self::COUNTRY_C);

        $this->assertSame([self::COUNTRY_C => 1], $this->mine());
    }

    public function test_a_host_with_no_country_is_not_a_country(): void
    {
        $this->stream(null);

        $rows = $this->getJson('/api/live/streams/countries')->assertOk()->json('data');
        $this->assertNotContains(null, array_column($rows, 'country_id'));
        $this->assertNotContains(0, array_column($rows, 'country_id'));
    }

    public function test_a_deleted_host_does_not_keep_his_country_in_the_list(): void
    {
        $gone = $this->stream(self::COUNTRY_A);
        $this->stream(self::COUNTRY_B);
        $this->assertSame([self::COUNTRY_A => 1, self::COUNTRY_B => 1], $this->mine());

        User::query()->whereKey($gone->owner_id)->first()->delete();

        $this->assertSame([self::COUNTRY_B => 1], $this->mine(), 'the country page would be empty: the list of streams does not show a deleted host');
    }

    public function test_the_list_costs_the_same_queries_for_3_streams_as_for_30(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson('/api/live/streams/countries')->assertOk();
            $n = count(array_filter(DB::getQueryLog(), fn ($q) => ! preg_match('/(translation_versions|settings)/i', $q['query'])));
            DB::disableQueryLog();

            return $n;
        };
        for ($i = 0; $i < 3; $i++) {
            $this->stream(self::COUNTRY_A);
        }
        $count();
        $few = $count();
        for ($i = 0; $i < 27; $i++) {
            $this->stream($i % 2 === 0 ? self::COUNTRY_B : self::COUNTRY_C);
        }
        $this->assertSame($few, $count());
    }
}
