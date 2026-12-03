<?php

namespace Tests\Feature\Admin;

use App\Admin\Support\UserGridColumns;
use Tests\TestCase;

/**
 * UserGridColumns::BASE_KEYS is the list of columns the users screen draws itself: a feature that registers one of those keys is
 * ignored. A column the controller draws but the list lacks lets a feature register the same key and the grid gets it twice
 * (the Devices column was once drawn without being listed).
 */
class UserGridBaseKeysCoverTheDrawnColumnsTest extends TestCase
{
    private function drawnKeys(): array
    {
        $source = (string) file_get_contents(app_path('Admin/Controllers/UserController.php'));
        preg_match_all('/\$grid->column\(\'([A-Za-z0-9_.-]+)\'/', $source, $m);

        return array_values(array_unique($m[1]));
    }

    public function test_every_column_the_users_screen_draws_is_a_base_key(): void
    {
        $drawn = $this->drawnKeys();
        $this->assertContains('versions', $drawn, 'the scan no longer sees the controller grid columns');

        $this->assertSame([], array_values(array_diff($drawn, UserGridColumns::BASE_KEYS)));
    }

    public function test_a_feature_cannot_draw_a_key_the_base_draws(): void
    {
        UserGridColumns::flush();
        foreach ($this->drawnKeys() as $key) {
            UserGridColumns::register($key, 'fixture_owner', 'Fixture', fn () => 'x');
        }

        $grid = new class {
            public array $keys = [];

            public function column(string $key, string $label)
            {
                $this->keys[] = $key;

                return new class {
                    public function __call($n, $a)
                    {
                        return $this;
                    }
                };
            }
        };
        UserGridColumns::apply($grid, 'users', null);
        UserGridColumns::flush();

        $this->assertSame([], $grid->keys);
    }
}
