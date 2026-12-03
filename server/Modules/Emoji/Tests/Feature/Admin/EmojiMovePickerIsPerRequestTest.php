<?php

namespace Modules\Emoji\Tests\Feature\Admin;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Emoji\Actions\MoveEmojiCategoryAction;
use Tests\Support\FillsRows;
use Tests\TestCase;

/**
 * MoveEmojiCategoryAction::getCategoryOptions() answers the picker of every row of a grid from one query. The list was kept in a static
 * property, which outlives the request: under Octane a worker serves many requests, so the next one saw this one's categories (and language).
 * It is kept on the request now.
 */
class EmojiMovePickerIsPerRequestTest extends TestCase
{
    use DatabaseTransactions, FillsRows;

    private function newRequest(): Request
    {
        $request = Request::create('/admin/emojis', 'GET');
        $this->app->instance('request', $request);

        return $request;
    }

    private function category(string $name): int
    {
        return $this->fillRow('emoji_categories', ['title' => json_encode(['en' => $name])]);
    }

    public function test_one_request_reads_the_categories_once_and_the_next_request_reads_them_again(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }

        $first = $this->category('QA-EMOJI-A');

        $this->newRequest();
        $asked = 0;
        DB::listen(function ($query) use (&$asked) {
            if (str_starts_with(strtolower($query->sql), 'select') && str_contains($query->sql, 'emoji_categories')) {
                $asked++;
            }
        });

        $a = MoveEmojiCategoryAction::getCategoryOptions();
        $again = MoveEmojiCategoryAction::getCategoryOptions();
        $this->assertSame($a, $again);
        $this->assertSame(1, $asked, 'the rows of one grid must share one query');
        $this->assertSame('QA-EMOJI-A', $a[$first]);

        // a category is added between two requests served by the same worker
        $second = $this->category('QA-EMOJI-B');
        $this->newRequest();

        $b = MoveEmojiCategoryAction::getCategoryOptions();

        $this->assertArrayHasKey($second, $b, 'the next request still saw the list of the previous one');
        $this->assertSame(2, $asked);
    }

    public function test_the_list_does_not_live_in_a_static_property(): void
    {
        // the ones this class declares (its Encore parent has statics of its own)
        $static = array_values(array_map(
            fn (\ReflectionProperty $p) => $p->getName(),
            array_filter(
                (new \ReflectionClass(MoveEmojiCategoryAction::class))->getProperties(\ReflectionProperty::IS_STATIC),
                fn (\ReflectionProperty $p) => $p->getDeclaringClass()->getName() === MoveEmojiCategoryAction::class
            )
        ));

        $this->assertSame([], $static, 'a static outlives the request under Octane');
    }
}
