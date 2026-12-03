<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use Tests\TestCase;

/**
 * GET /api/colors and /api/colors/v2 are the app's theme: the base serves them. They used to live in Modules/Color, so on a base
 * with that module off the app got a 404 and rendered a white screen (found on the first base-only run).
 */
final class ThemeColorsAreServedByTheBaseTest extends TestCase
{
    public function test_both_urls_answer_with_the_brand_colours(): void
    {
        foreach (['/api/colors', '/api/colors/v2'] as $url) {
            $response = $this->getJson($url);

            $response->assertOk();
            $this->assertNotSame('', (string) $response->getContent());
            $this->assertStringContainsString('#', (string) $response->getContent(), "{$url} carries colour values");
        }
    }

}
