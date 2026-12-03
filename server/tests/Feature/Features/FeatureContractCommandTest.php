<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use Tests\TestCase;

/** feature:contract reads files only: the command's door (arguments, exit code, json shape). */
final class FeatureContractCommandTest extends TestCase
{
    public function test_it_needs_a_slug_or_all(): void
    {
        $this->artisan('feature:contract')->assertExitCode(2);
    }

    public function test_an_unknown_feature_is_an_error(): void
    {
        $this->artisan('feature:contract', ['feature' => 'no_such_feature'])->assertExitCode(1);
    }

    public function test_json_lists_every_item_per_feature_and_the_exit_code_follows_the_required_gaps(): void
    {
        $exit = \Illuminate\Support\Facades\Artisan::call('feature:contract', ['--all' => true, '--json' => true]);
        $out = json_decode(\Illuminate\Support\Facades\Artisan::output(), true);
        $this->assertIsArray($out);
        $this->assertSame(count($out['rows']), $out['features']);
        $this->assertSame($out['failing'] > 0 ? 1 : 0, $exit);
        foreach ($out['rows'] as $row) {
            $this->assertSame(array_keys(\App\Features\FeatureContract::ITEMS), array_keys($row['items']));
        }
    }
}
