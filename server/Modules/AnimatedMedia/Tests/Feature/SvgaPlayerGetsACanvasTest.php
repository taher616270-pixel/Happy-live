<?php

declare(strict_types=1);

namespace Modules\AnimatedMedia\Tests\Feature;

use PHPUnit\Framework\TestCase;

/**
 * The shared web player gives svga.min.js a canvas (a div made it call getContext on the div: "getContext is not a function" for every animated picture
 * in the panel), plays a box only while it is on screen, runs at most 12 at once, and leaves the players to another copy that is already on the page.
 * The browser is a fake one (Tests/js/svga_canvas.mjs), the library a fake that calls getContext on what it is given, like the real one.
 */
final class SvgaPlayerGetsACanvasTest extends TestCase
{
    /** @return array<string,mixed> */
    private function run_(): array
    {
        if (! str_starts_with(trim((string) @shell_exec('node --version 2>&1')), 'v')) {
            $this->markTestSkipped('node is not available');
        }
        $json = (string) shell_exec('node ' . escapeshellarg(dirname(__DIR__) . '/js/svga_canvas.mjs') . ' 2>&1');
        $r = json_decode($json, true);
        $this->assertIsArray($r, $json);

        return $r;
    }

    public function test_the_player_and_the_parser_are_given_a_canvas_of_the_size_of_the_box(): void
    {
        $r = $this->run_();

        $this->assertSame([], $r['errors']);
        $this->assertSame([true], $r['playersAreCanvases'], 'a player was given something that is not a canvas');
        $this->assertSame([true], $r['parsersAreCanvases'], 'the parser was given something that is not a canvas');
        $this->assertSame([80, 60], $r['canvasSize']);
        $this->assertSame([50, 40], $r['stageCanvasSize']);
        $this->assertSame([true], $r['stagePlayer']);
        $this->assertSame([true], $r['stageParser']);
    }

    public function test_a_box_loads_and_plays_only_while_it_is_on_screen(): void
    {
        $r = $this->run_();

        $this->assertSame(0, $r['loadsBeforeVisible'], 'a box off screen loaded its file');
        $this->assertSame(1, $r['loadsAfterVisible']);
        $this->assertSame(1, $r['stoppedAfterLeaving'], 'a box that left the screen kept playing');
        $this->assertSame(1, $r['loadsAfterReturn'], 'coming back plays the loaded file, it does not load it again');
        $this->assertSame(1, $r['stageStopped']);
    }

    public function test_at_most_twelve_run_at_once_and_a_leaving_box_hands_over_its_place(): void
    {
        $r = $this->run_();

        $this->assertSame(12, $r['loadsWith20Visible']);
        $this->assertSame(12, $r['runningWith20Visible']);
        $this->assertSame(13, $r['loadsAfterOneLeft'], 'the first waiting box starts when one leaves');
        $this->assertSame(12, $r['runningAfterOneLeft']);
        $this->assertSame(13, $r['loadsAfterAWaitingOneLeft'], 'a waiting box that leaves starts nothing');
    }

    public function test_a_box_beyond_the_twelve_waits_as_a_still_not_as_an_empty_box(): void
    {
        $r = $this->run_();

        $this->assertSame(1, $r['box14Children'], 'a waiting box has no canvas: it shows empty');
        $this->assertSame(8, $r['waitingFrames'], 'every waiting box of the 20 shows its first frame, without playing');
        $this->assertSame(12, $r['loadsWith20Visible'], 'a still must not start an animation');
    }

    public function test_a_waiting_product_picture_keeps_its_poster(): void
    {
        $r = $this->run_();

        $this->assertSame([true, true], $r['posterStages']['keepPoster'], 'the poster of a waiting stage was replaced');
        $this->assertSame(12, $r['posterStages']['loadedForWaiting'], 'a stage with a poster must not parse its file while it waits');
    }

    public function test_every_file_is_tried_and_a_failing_one_keeps_no_place(): void
    {
        $r = $this->run_();

        $this->assertSame(14, $r['failing']['tried'], 'a failing file kept its place and the boxes behind it never started');
        $this->assertSame(0, $r['failing']['running'], 'a failed file is still holding a place');
        $this->assertSame([], $r['failing']['errors']);
    }

    public function test_a_box_taken_out_of_the_page_stops_its_observer_clears_its_player_and_gives_its_place_back(): void
    {
        $r = $this->run_();

        $this->assertSame(['running' => 12, 'started' => 12], $r['removed']['before']);
        $this->assertSame(3, $r['removed']['disconnected'], 'the observer of a removed box is still watching');
        $this->assertSame(3, $r['removed']['cleared'], 'the player of a removed box was not cleared');
        $this->assertSame(11, $r['removed']['running'], '3 places went back and the 2 waiting boxes took theirs');
        $this->assertSame(14, $r['removed']['started']);
        $this->assertTrue($r['removed']['loadedFlagCleared'], 'a box put back on the page would never start again');
    }

    public function test_another_copy_on_the_page_keeps_the_players_and_this_file_binds_no_second_one(): void
    {
        $r = $this->run_();

        $this->assertSame(0, $r['elsewhere']['observers']);
        $this->assertSame([], $r['elsewhere']['kinds']);
        $this->assertSame(['pjax:complete'], $r['elsewhere']['jq'], 'only the upload preview listens: no second modal/pjax player binding');
        $this->assertSame(['shown.bs.modal pjax:complete', 'pjax:complete'], $r['jq'], 'bound once');
        $this->assertSame(0, $r['noPlayerObservers']);
    }
}
