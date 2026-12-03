<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature;

use App\Admin\Support\PanelSlots;
use App\Admin\Support\UserGridColumns;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Support\FillsRows;
use Tests\TestCase;

/**
 * Octane: one worker serves many requests. The users grid reads a country once per request (not per row), but that memo must die with
 * the request - an admin who edits a flag or a name must see it on the very next request of the same worker.
 */
final class CountryFlagMemoIsPerRequestTest extends TestCase
{
    use DatabaseTransactions;
    use FillsRows;

    private function country(): int
    {
        return $this->fillRow('countries', ['name' => 'Before', 'e_name' => 'Before', 'status' => '1', 'flag' => 'flags/before.png']);
    }

    private function user(int $countryId): User
    {
        return (new User)->forceFill(['country_id' => $countryId]);
    }

    private function marker(): \Closure
    {
        return PanelSlots::get('user.card_marker', 'country')['marker'];
    }

    private function column(): \Closure
    {
        $columns = (new \ReflectionProperty(UserGridColumns::class, 'columns'))->getValue();

        return $columns['country_id']['display'];
    }

    public function test_the_card_flag_is_read_again_by_the_next_request(): void
    {
        $id = $this->country();
        $marker = $this->marker();

        $this->app->instance('request', Request::create('/first'));
        $this->assertStringContainsString('before.png', $marker($this->user($id))['src']);

        DB::table('countries')->where('id', $id)->update(['flag' => 'flags/after.png']);

        // same request: the memo answers - one read per request, not per row
        $reads = 0;
        DB::listen(function () use (&$reads) {
            $reads++;
        });
        $this->assertStringContainsString('before.png', $marker($this->user($id))['src']);
        $this->assertSame(0, $reads, 'a second row of the same request must not read the country again');

        $this->app->instance('request', Request::create('/second'));
        $this->assertStringContainsString('after.png', $marker($this->user($id))['src'], "the second request served the first request's flag");
    }

    public function test_the_grid_column_name_is_read_again_by_the_next_request(): void
    {
        $id = $this->country();
        $display = $this->column();
        $render = fn (): string => \Closure::bind($display, $this->user($id), User::class)();

        $this->app->instance('request', Request::create('/first'));
        $before = $render();
        $this->assertStringContainsString('Before', $before);

        DB::table('countries')->where('id', $id)->update(['name' => 'After', 'e_name' => 'After']);

        $reads = 0;
        DB::listen(function () use (&$reads) {
            $reads++;
        });
        $this->assertSame($before, $render());
        $this->assertSame(0, $reads, 'a second row of the same request must not read the country again');

        $this->app->instance('request', Request::create('/second'));
        $this->assertNotSame($before, $render(), "the second request served the first request's name");
    }
}
