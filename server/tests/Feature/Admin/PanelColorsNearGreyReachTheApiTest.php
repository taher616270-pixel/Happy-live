<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Support\PanelColors;
use App\Support\PanelPalette;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The whole way, as the owner will walk it: a colour typed in the panel that is a step off white or black (PanelPaletteNearGreyTest holds the
 * rule) is stored as it was typed, and the phones are served exactly what the grey is served, in both looks and under the old colour keys.
 */
class PanelColorsNearGreyReachTheApiTest extends TestCase
{
    use DatabaseTransactions, ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        Cache::flush();
    }

    private function admin(): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-near-grey-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'QA',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    private function saveInThePanel(string $role, string $hex): void
    {
        $this->actingAs($this->admin(), 'admin')->post('/admin/app-colors/update', ['colors' => [$role => $hex]])->assertRedirect();
    }

    private function stored(string $role): ?string
    {
        $v = DB::table('settings')->where('key', PanelColors::key($role))->value('value');

        return $v === null ? null : (string) $v;
    }

    /** @return array<string, mixed> what a phone is served now, the colours version left out (it moves with every save) */
    private function served(): array
    {
        $data = $this->getJson('/api/colors')->assertOk()->json('data');
        unset($data['palette']['version']);

        return $data;
    }

    private function chroma(string $hex): int
    {
        $c = PanelPalette::rgb(substr($hex, -6));

        return max($c) - min($c);
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> */
    public static function stepsOff(): array
    {
        return [
            'a primary a step off white' => ['primary', '#FFFFFE', '#FFFFFF'],
            'a primary a step off white the other way' => ['primary', '#FEFFFF', '#FFFFFF'],
            'a primary a step off black' => ['primary', '#000001', '#000000'],
            'a second colour a step off black' => ['secondary', '#010000', '#000000'],
            'a page a step off white' => ['background', '#FFFFFE', '#FFFFFF'],
            'a card a step off white' => ['card', '#FEFFFF', '#FFFFFF'],
            'a top bar two steps off white' => ['header', '#FDFFFF', '#FEFEFE'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('stepsOff')]
    public function test_a_colour_a_step_off_a_grey_is_stored_as_typed_and_served_as_the_grey(string $role, string $typed, string $grey): void
    {
        $this->saveInThePanel($role, $grey);
        $asGrey = $this->served();

        $this->saveInThePanel($role, $typed);
        $asTyped = $this->served();

        $this->assertSame($typed, $this->stored($role), 'the panel keeps what the admin typed');
        $this->assertSame($asGrey, $asTyped, 'and the phones are served what the grey is served: both looks, and the old keys that follow the light look');
    }

    public function test_the_tab_of_a_primary_a_step_off_white_is_grey_not_olive(): void
    {
        $this->saveInThePanel('primary', '#FFFFFE');

        $palette = $this->served()['palette'];

        foreach (['light', 'dark'] as $mode) {
            $this->assertSame(0, $this->chroma($palette[$mode]['nav_active']), "$mode nav_active {$palette[$mode]['nav_active']}");
        }
        $this->assertSame(0, $this->chroma($this->served()['bottom_nav']['active_color']), 'and so is the old key of it');
    }
}
