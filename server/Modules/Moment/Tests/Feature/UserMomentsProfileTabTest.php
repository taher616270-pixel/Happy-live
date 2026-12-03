<?php

declare(strict_types=1);

namespace Modules\Moment\Tests\Feature;

use App\Admin\Support\ProfileTabs;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Modules\Moment\Admin\UserMomentsTab;
use Modules\Moment\Entities\Moment;
use Tests\TestCase;

/**
 * PORTS (Reem): the panel's user profile shows the moments tab because the moments feature registered it, not because
 * the base profile names moments. Only an admin who may browse users sees it, and it lists that user's posts only.
 */
final class UserMomentsProfileTabTest extends TestCase
{
    use DatabaseTransactions;

    /** @var array<string,mixed> the registry as the booted app had it: every test here flushes it and registers its own tabs */
    private array $registry = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['tabs', 'renamed'] as $name) {
            $property = new \ReflectionProperty(ProfileTabs::class, $name);
            $property->setAccessible(true);
            $this->registry[$name] = $property->getValue();
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->registry as $name => $value) {
            $property = new \ReflectionProperty(ProfileTabs::class, $name);
            $property->setAccessible(true);
            $property->setValue(null, $value);
        }
        parent::tearDown();
    }

    private function admin(array $can): object
    {
        return new class($can)
        {
            public function __construct(private array $can) {}

            public function can(string $p): bool
            {
                return in_array($p, $this->can, true);
            }
        };
    }

    public function test_the_moments_provider_registers_the_tab_under_its_own_name(): void
    {
        ProfileTabs::flush();
        UserMomentsTab::register();
        UserMomentsTab::register(); // booting twice is quiet

        $this->assertSame('moments', ProfileTabs::registered()['moments']);
        $this->assertSame(['moments'], array_column(ProfileTabs::visibleTo($this->admin(['browse-moment'])), 'key'));
        $this->assertSame([], ProfileTabs::visibleTo($this->admin([])));
    }

    public function test_the_tab_lists_the_users_own_moments_only_and_is_closed_to_an_admin_without_the_permission(): void
    {
        ProfileTabs::flush();
        UserMomentsTab::register();
        $mine = User::factory()->create();
        $other = User::factory()->create();
        Moment::query()->create(['user_id' => $mine->id, 'description' => 'MINE-POST-ZZ']);
        Moment::query()->create(['user_id' => $other->id, 'description' => 'THEIRS-POST-ZZ']);

        $html = ProfileTabs::render('moments', $mine, Request::create('/admin/users/' . $mine->id), $this->admin(['browse-moment']));

        $this->assertStringContainsString('MINE-POST-ZZ', (string) $html);
        $this->assertStringNotContainsString('THEIRS-POST-ZZ', (string) $html);
        $this->assertNull(ProfileTabs::render('moments', $mine, Request::create('/'), $this->admin([])));
    }

    /** A post's text is written by a user and read by the admin: it must never reach the page as markup. */
    public function test_a_posts_text_is_escaped_in_the_tab(): void
    {
        ProfileTabs::flush();
        UserMomentsTab::register();
        $author = User::factory()->create();
        Moment::query()->create(['user_id' => $author->id, 'description' => '"><script>alert(1)</script>']);

        $html = (string) ProfileTabs::render('moments', $author, Request::create('/'), $this->admin(['browse-moment']));

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringNotContainsString('data-description=""><script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    public function test_the_tab_is_listed_at_its_declared_place_and_newest_post_first(): void
    {
        ProfileTabs::flush();
        UserMomentsTab::register();
        ProfileTabs::register('aaa-first', 'x', 'x', fn () => '', null, 10);
        ProfileTabs::register('zzz-last', 'x', 'x', fn () => '', null, 90);
        ProfileTabs::register('zz-tie', 'x', 'x', fn () => '', null, 40); // same place: the key decides, moments sorts first
        $this->assertSame(['aaa-first', 'moments', 'zz-tie', 'zzz-last'], array_column(ProfileTabs::visibleTo($this->admin(['browse-moment'])), 'key'));

        $author = User::factory()->create();
        $old = Moment::query()->create(['user_id' => $author->id, 'description' => 'OLDPOST', 'created_at' => now()->subDay()]);
        Moment::query()->create(['user_id' => $author->id, 'description' => 'NEWPOST', 'created_at' => now()]);
        \Illuminate\Support\Facades\DB::table('moment')->where('id', $old->id)->update(['created_at' => now()->subDay()]);
        $html = (string) ProfileTabs::render('moments', $author, Request::create('/'), $this->admin(['browse-moment']));
        $this->assertLessThan(strpos($html, 'OLDPOST'), strpos($html, 'NEWPOST'));
    }
}
