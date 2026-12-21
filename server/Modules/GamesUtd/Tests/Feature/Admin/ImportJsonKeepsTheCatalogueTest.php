<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Tests\Feature\Admin;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\GamesUtd\Tests\Support\PlaysGames;
use Tests\TestCase;

/** Importing again brings the new links and keeps what the admin wrote; a bad import writes nothing. */
final class ImportJsonKeepsTheCatalogueTest extends TestCase
{
    use DatabaseTransactions;
    use PlaysGames;

    private const URL = '/admin/all-games/import-json';

    private function import(array $input): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->employee(['edit-games']), 'admin')->from('/admin/all-games')->post(self::URL, $input);
    }

    private function listed(string $id, string $link = 'a'): array
    {
        return ['gameId' => $id, 'name' => 'Provider ' . $id, 'full_url' => 'https://games.invalid/' . $link];
    }

    public function test_a_name_written_in_the_panel_stays_and_the_links_follow_the_import(): void
    {
        $id = 'imp-' . uniqid();
        $this->import(['json_data' => json_encode([$this->listed($id)])])->assertRedirect();
        DB::table('all_games')->where('custom_id', $id)->update(['name' => 'written in the panel', 'is_enable' => 0]);

        $this->import(['json_data' => json_encode([$this->listed($id, 'b')])])->assertRedirect();

        $row = DB::table('all_games')->where('custom_id', $id)->get();
        $this->assertCount(1, $row);
        $this->assertSame(['written in the panel', 0, 'https://games.invalid/b'], [$row[0]->name, (int) $row[0]->is_enable, $row[0]->url]);
    }

    public function test_the_known_games_are_read_once_however_long_the_list_is(): void
    {
        $games = array_map(fn (int $n) => $this->listed('imp-' . $n . uniqid()), range(1, 12));
        $this->import(['json_data' => json_encode($games)])->assertRedirect();

        $reads = 0;
        DB::listen(function ($query) use (&$reads): void {
            $reads += (int) (str_starts_with($query->sql, 'select') && str_contains($query->sql, 'from `all_games`') && str_contains($query->sql, 'custom_id'));
        });
        $this->import(['json_data' => json_encode($games)])->assertRedirect();

        $this->assertSame(1, $reads);
    }

    public function test_one_bad_row_stops_the_import_before_anything_is_written(): void
    {
        $id = 'imp-' . uniqid();
        $this->import(['json_data' => json_encode([$this->listed($id), ['gameId' => 'x']])])->assertRedirect();

        $this->assertSame(0, DB::table('all_games')->where('custom_id', $id)->count());
    }

    public function test_the_link_s_certificate_is_checked(): void
    {
        $id = 'imp-' . uniqid();
        $verify = null;
        Http::fake(function ($request, array $options) use (&$verify, $id) {
            $verify = $options['verify'] ?? true;

            return Http::response([$this->listed($id)]);
        });

        $this->import(['json_url' => 'https://games.invalid/list.json'])->assertRedirect();

        $this->assertNotFalse($verify);
        $this->assertSame(1, DB::table('all_games')->where('custom_id', $id)->count());
    }

    public function test_a_link_that_does_not_open_shows_no_internal_text(): void
    {
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('cURL error 60: internal-host.local'));

        $this->import(['json_url' => 'https://games.invalid/list.json'])->assertRedirect();

        $toast = (string) json_encode(session('toastr')?->all());
        $this->assertStringContainsString('error', $toast);
        $this->assertStringNotContainsString('internal-host', $toast);
    }
}
