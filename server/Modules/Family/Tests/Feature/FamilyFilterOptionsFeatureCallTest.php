<?php

namespace Modules\Family\Tests\Feature;

use App\Admin\Support\PanelSlots;
use Illuminate\Support\Facades\DB;
use Modules\Family\Support\FamilyFilterOptions;
use Tests\Feature\Regression\RegressionTestCase;

/** The families' dropdown is the families' own (FamilyFilterOptions) and the user grids' family box is filled into the place 'users.filter' by the real provider (no flush, no re-register here) */
class FamilyFilterOptionsFeatureCallTest extends RegressionTestCase
{
    private function family(string $name, int $status, int $ownerId): int
    {
        return (int) DB::table('families')->insertGetId([
            'name' => $name, 'user_id' => $ownerId, 'status' => $status, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_the_families_feature_fills_the_user_grids_family_box_at_boot(): void
    {
        $entry = PanelSlots::get('users.filter', 'family');

        $this->assertNotNull($entry);
        $this->assertSame('where', $entry['kind']);
        $this->assertSame(['users', 'portal-users'], $entry['grids']);
    }

    public function test_the_family_box_finds_a_family_by_id_or_by_name(): void
    {
        $owner = $this->makeUser();
        $member = $this->makeUser(['family_id' => $this->family('QA-BOX-NAME', 1, $owner->id)]);
        // someone in another family (a non-numeric box text compares as 0 against family_id, so a user with no family would match it)
        $other = $this->makeUser(['family_id' => $this->family('QA-BOX-OTHER', 1, $owner->id)]);
        $apply = PanelSlots::get('users.filter', 'family')['apply'];

        $byId = \App\Models\User::query()->where(fn ($q) => $apply($q, (string) $member->family_id))->pluck('id')->all();
        $byName = \App\Models\User::query()->where(fn ($q) => $apply($q, 'QA-BOX-NA'))->pluck('id')->all();

        $this->assertContains($member->id, $byId);
        $this->assertNotContains($other->id, $byId);
        $this->assertContains($member->id, $byName);
        $this->assertNotContains($other->id, $byName);
    }

    public function test_the_filter_lists_active_families_only_behind_the_no_family_option(): void
    {
        $owner = $this->makeUser();
        $a = $this->family('QA-W6-ACTIVE-A', 1, $owner->id);
        $b = $this->family('QA-W6-ACTIVE-B', 1, $owner->id);
        $off = $this->family('QA-W6-OFF', 0, $owner->id);

        $options = FamilyFilterOptions::options();

        $this->assertSame(0, array_key_first($options));
        $this->assertSame(__('no family'), $options[0]);
        $this->assertSame('QA-W6-ACTIVE-A', $options[$a]);
        $this->assertSame('QA-W6-ACTIVE-B', $options[$b]);
        $this->assertArrayNotHasKey($off, $options);
    }
}
