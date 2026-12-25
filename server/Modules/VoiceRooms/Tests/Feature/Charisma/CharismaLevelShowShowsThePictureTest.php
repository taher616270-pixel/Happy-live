<?php

namespace Modules\VoiceRooms\Tests\Feature\Charisma;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\VoiceRooms\Charisma\Admin\CharismaLevelController;
use Tests\TestCase;

/** The show page of a charisma level printed the stored path as text (files/image_x.png); it shows the picture, like the list does. */
class CharismaLevelShowShowsThePictureTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_show_builder_draws_an_img_and_does_not_print_the_path_as_text(): void
    {
        $level = DB::table('charisma_levels')->insertGetId(['name' => 'TST-CH', 'level' => 987001, 'points' => 987001001, 'image' => 'files/image_qa_show.png', 'created_at' => now(), 'updated_at' => now()]);

        $detail = new \ReflectionMethod(CharismaLevelController::class, 'detail');
        $detail->setAccessible(true);
        $html = (string) $detail->invoke(new CharismaLevelController, $level)->render();

        $this->assertStringContainsString('987001', $html, 'the builder rendered this level');
        $this->assertMatchesRegularExpression('#<img[^>]+src="[^"]*files/image_qa_show\.png"#', $html);
        $this->assertDoesNotMatchRegularExpression('#>\s*files/image_qa_show\.png\s*<#', $html, 'the path is not a text node');
    }
}
