<?php

namespace Modules\Targets\Tests\Feature\Targets;

use Illuminate\Support\Facades\DB;
use Modules\Targets\Entities\UnitTargetPolicy;
use Modules\Targets\Services\Earnings\UnitTargetSystem;
use Modules\Targets\Tests\Concerns\SetsUpUnitTargetPolicyCases;
use Tests\TestCase;

/**
 * The unit target's POLICY: a version is created from the screen and is insert-only after; the bounds (positive unit, 0..100
 * percentages, never retroactive) are enforced on the server; only platform admins reach the screen; an edit is a new version
 * and cannot restate what a past instant was priced at. The switch is in UnitTargetSwitchTest.
 */
class UnitTargetPolicyTest extends TestCase
{
    use SetsUpUnitTargetPolicyCases;

    public function test_a_policy_version_is_saved_as_written(): void
    {
        $response = $this->savePolicy();

        $response->assertStatus(302);
        $response->assertSessionHasNoErrors();

        $policy = UnitTargetPolicy::inForceAt();

        $this->assertNotNull($policy, 'the version was not written');
        $this->assertSame(10000, $policy->unit_diamonds);
        $this->assertSame('1.0000', (string) $policy->unit_amount);
        $this->assertSame('10.00', (string) $policy->agency_percent);
        $this->assertSame('5.00', (string) $policy->bd_percent);
        $this->assertNull($policy->host_percent, 'the panel never writes the 2026-09-23 shape');
        $this->assertNull($policy->app_percent, 'legacy units have no app share at all');
        // Identity comes from the session, never from the request.
        $this->assertSame((int) $this->platformAdmin->id, (int) $policy->created_by);
    }

    /**
     * agency_percent and bd_percent are each a percentage OF unit_amount, paid ON TOP OF
     * the host's dollar figure, so their sum has no ceiling and no case tests one.
     */
    public static function illegalPolicies(): array
    {
        return [
            'zero diamonds per unit' => [['unit_diamonds' => '0']],
            'negative diamonds per unit' => [['unit_diamonds' => '-1']],
            // BIGINT column: a fraction is refused, never stored as 0
            'fractional diamonds per unit' => [['unit_diamonds' => '0.4']],
            'fractional diamonds per unit above one' => [['unit_diamonds' => '10000.5']],
            'diamonds per unit in exponent form' => [['unit_diamonds' => '1e3']],
            'diamonds per unit that is not a number at all' => [['unit_diamonds' => 'a lot']],
            // PHP_INT_MAX + 1: cast to int it saturates to PHP_INT_MAX and
            // compared equal to it, so the stored count was not the one typed.
            'diamonds per unit past what a PHP int holds' => [['unit_diamonds' => '9223372036854775808']],
            // 22 digits reached MySQL and came back as an uncaught 1264 - a 500
            // where a form error belongs.
            'diamonds per unit of twenty-two digits' => [['unit_diamonds' => '9999999999999999999999']],
            'agency percent above 100' => [['agency_percent' => '100.01']],
            'agency percent below zero' => [['agency_percent' => '-1']],
            'agency percent below the column scale' => [['agency_percent' => '0.004']],
            'bd percent with three decimals' => [['bd_percent' => '10.005']],
            'bd percent above 100' => [['bd_percent' => '101']],
            'bd percent below zero' => [['bd_percent' => '-0.5']],
            'retroactive by a year' => [self::scheduled('2026-01-01 00:00:00')],
            // No grace: a start time two seconds old is a start time in the
            // past. A 60-second grace used to live here and it re-priced an
            // instant 45 seconds old.
            'retroactive by two seconds' => [self::scheduled('@two-seconds-ago')],
            'no effective_from' => [self::scheduled('')],
            'effective_from that is not a date' => [self::scheduled('whenever')],
        ];
    }

    /** @dataProvider illegalPolicies */
    public function test_an_illegal_policy_is_refused_and_writes_nothing(array $overrides): void
    {
        if (($overrides['effective_from'] ?? null) === '@two-seconds-ago') {
            $overrides['effective_from'] = now()->subSeconds(2)->format('Y-m-d H:i:s');
        }

        $before = UnitTargetPolicy::query()->count();

        $response = $this->savePolicy($overrides);

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame(
            $before,
            UnitTargetPolicy::query()->count(),
            'an illegal policy was written: ' . json_encode($overrides)
        );
    }

    /**
     * Surrounding whitespace is trimmed rather than refused, and the stored
     * value is exact - nothing is truncated, which is the whole point of the
     * integrality check.
     */
    public function test_a_padded_whole_number_of_diamonds_is_stored_exactly(): void
    {
        $this->savePolicy(['unit_diamonds' => ' 5 '])->assertStatus(302);

        $this->assertSame(5, UnitTargetPolicy::inForceAt()?->unit_diamonds);
    }

    /**
     * The smallest percentage the column can hold exactly is legal - the guard
     * refuses what would be ROUNDED, not what is merely small. unit_amount is
     * not part of this: the panel fixes it at self::UNIT_AMOUNT ('1.00').
     */
    public function test_the_smallest_value_each_column_holds_exactly_is_accepted(): void
    {
        $this->savePolicy(['agency_percent' => '0.01', 'bd_percent' => '0'])
            ->assertStatus(302);

        $policy = UnitTargetPolicy::inForceAt();

        $this->assertSame('1.0000', (string) $policy?->unit_amount);
        $this->assertSame('0.01', (string) $policy?->agency_percent);
    }

    /**
     * Trailing zeros are not rounding: decimal(5,2) holds '10.000' as 10.00
     * exactly, so refusing it said "this would be rounded" about a value that
     * would not be. unit_amount is not in this case: it is no longer a submitted field to have trailing zeros on.
     */
    public function test_trailing_zeros_past_the_scale_are_accepted(): void
    {
        $this->savePolicy(['agency_percent' => '10.000'])->assertStatus(302);

        $policy = UnitTargetPolicy::inForceAt();

        $this->assertSame('1.0000', (string) $policy?->unit_amount);
        $this->assertSame('10.00', (string) $policy?->agency_percent);
    }

    /**
     * The string that was validated is the string that is stored. trim() strips
     * a NUL, so the guard called "1.00\0" legal and then handed MySQL the NUL
     * it had not seen: 1265, a 500, from a value that had just passed. (Over
     * HTTP the TrimStrings middleware removes it first, which is exactly why
     * this has to be asserted at the model.)
     */
    public function test_the_value_that_was_validated_is_the_value_that_is_stored(): void
    {
        UnitTargetPolicy::create([
            'unit_diamonds' => ' 10000 ',
            'unit_amount' => "1.00\0",
            'agency_percent' => " 10 ",
            'bd_percent' => '5',
            'effective_from' => now()->addMinute(),
        ]);

        $policy = UnitTargetPolicy::newest();

        $this->assertSame(10000, $policy->unit_diamonds);
        $this->assertSame('1.0000', (string) $policy->unit_amount);
        $this->assertSame('10.00', (string) $policy->agency_percent);
    }

    public function test_the_model_refuses_an_illegal_version_whoever_writes_it(): void
    {
        foreach ([
            'percent out of range' => ['agency_percent' => '120'],
            'percent below the column scale' => ['agency_percent' => '0.004'],
            'fractional diamonds' => ['unit_diamonds' => '0.4'],
            'exponent diamonds' => ['unit_diamonds' => '1e3'],
            'zero diamonds' => ['unit_diamonds' => 0],
            'negative diamonds' => ['unit_diamonds' => -1],
            'diamonds past a PHP int' => ['unit_diamonds' => '9223372036854775808'],
            'zero amount' => ['unit_amount' => '0'],
            // the panel never submits unit_amount, so a negative one is tested here, on the model
            'negative amount' => ['unit_amount' => '-1'],
            'amount below the column scale' => ['unit_amount' => '0.00004'],
            // A PHP float smaller than the scale, which would stringify to
            // '4.0E-5' and round to zero on the way in.
            'amount as a tiny float' => ['unit_amount' => 0.00004],
        ] as $case => $overrides) {
            try {
                UnitTargetPolicy::create(array_merge([
                    'unit_diamonds' => '10000',
                    'unit_amount' => '1.0000',
                    'agency_percent' => '10',
                    'bd_percent' => '5',
                    'effective_from' => now()->addMinute(),
                ], $overrides));
                $this->fail("the model accepted an illegal version: {$case}");
            } catch (\DomainException) {
                // expected
            }
        }

        $this->assertSame(0, UnitTargetPolicy::query()->count());
    }

    public function test_a_version_can_never_be_updated_or_deleted_through_the_model(): void
    {
        $this->savePolicy();
        $policy = UnitTargetPolicy::inForceAt();

        try {
            $policy->update(['unit_amount' => '99.0000']);
            $this->fail('a policy version was updated');
        } catch (\DomainException) {
            // expected
        }

        try {
            $policy->delete();
            $this->fail('a policy version was deleted');
        } catch (\DomainException) {
            // expected
        }

        $this->assertSame('1.0000', (string) UnitTargetPolicy::find($policy->id)->unit_amount);
    }

    /**
     * The model hooks are no guard at all against a query-builder write - it
     * fires no model event - and both of these succeeded before the BEFORE
     * UPDATE / BEFORE DELETE triggers (2026_09_18_050000).
     */
    public function test_a_version_can_never_be_updated_or_deleted_through_the_query_builder(): void
    {
        $this->savePolicy();
        $id = UnitTargetPolicy::inForceAt()->id;

        foreach ([
            'builder update' => fn () => UnitTargetPolicy::query()->whereKey($id)->update(['unit_amount' => '99.0000']),
            'builder delete' => fn () => UnitTargetPolicy::query()->whereKey($id)->delete(),
            'raw update' => fn () => DB::table('unit_target_policies')->where('id', $id)->update(['unit_amount' => '99.0000']),
            'raw delete' => fn () => DB::table('unit_target_policies')->where('id', $id)->delete(),
        ] as $case => $write) {
            try {
                $write();
                $this->fail("history was restated by a {$case}");
            } catch (\Illuminate\Database\QueryException) {
                // expected: SIGNAL SQLSTATE '45000' from the table's trigger
            }
        }

        $row = DB::table('unit_target_policies')->where('id', $id)->first();
        $this->assertNotNull($row, 'the version was deleted');
        $this->assertSame('1.0000', (string) $row->unit_amount);
    }

    /**
     * THE ACCEPTANCE CASE: the legacy shape's price is
     * unit_amount alone - nothing here reads agency_target_diamonds_per_usd,
     * unlike the reverted shape whose host_percent needed the rate
     * to mean a dollar figure at all. Two wildly different rates must price
     * an identical policy identically.
     */
    public function test_the_host_amount_does_not_depend_on_the_diamond_rate(): void
    {
        $this->setRate(1000);
        $this->savePolicy(['unit_amount' => '1.0000'])->assertStatus(302);
        $firstId = UnitTargetPolicy::inForceAt()->id;

        $this->setRate(999999);
        $this->assertSame('1.0000', (string) UnitTargetPolicy::inForceAt()->unit_amount);
        $this->assertSame($firstId, UnitTargetPolicy::inForceAt()->id, 'the rate change alone must not require a new version');
    }

    /**
     * The point of the whole version design: a new policy prices the future and
     * leaves every earlier instant priced exactly as it was.
     */
    public function test_an_edit_cannot_change_what_a_past_instant_was_priced_at(): void
    {
        // A version that has been in force for a week, written the way the
        // engine will read it back (the screen cannot backdate - that is the
        // retroactive case above - so the history is seeded directly).
        $oldId = DB::table('unit_target_policies')->insertGetId([
            'unit_diamonds' => 10000, 'unit_amount' => '1.0000',
            'agency_percent' => '10.00', 'bd_percent' => '5.00',
            'effective_from' => now()->subWeek(),
            'created_by' => $this->platformAdmin->id,
            'created_at' => now()->subWeek(), 'updated_at' => now()->subWeek(),
        ]);

        $anInstantLastWeek = now()->subDays(3);

        // Same unit_amount/unit_diamonds as the seeded row (both legacy),
        // so this is an ordinary edit and not the sharp-jump case above.
        $this->savePolicy(['agency_percent' => '20']);

        $newId = UnitTargetPolicy::inForceAt()->id;
        $this->assertNotSame($oldId, $newId, 'the edit overwrote the version instead of adding one');

        $pricedThen = UnitTargetPolicy::inForceAt($anInstantLastWeek);

        $this->assertSame($oldId, (int) $pricedThen->id);
        $this->assertSame('1.0000', (string) $pricedThen->unit_amount);
        $this->assertSame('10.00', (string) $pricedThen->agency_percent);
    }

    public function test_an_account_with_every_slug_but_no_platform_role_is_refused(): void
    {
        $employee = $this->adminWithRole('unit-target-employee-' . uniqid(), [
            'agencies.browse-target-settings', 'agencies.edit-target-settings',
        ]);

        $this->actingAs($employee, 'admin')->get('/admin/unit-target')->assertStatus(403);
        $this->actingAs($employee, 'admin')->get('/admin/unit-target/create')->assertStatus(403);
        $this->actingAs($employee, 'admin')->post('/admin/unit-target', $this->payload())->assertStatus(403);
        $this->actingAs($employee, 'admin')
            ->post('/admin/unit-target/switch', ['system' => UnitTargetSystem::UNIT])
            ->assertStatus(403);

        $this->assertSame(0, UnitTargetPolicy::query()->count());
        $this->assertSame(UnitTargetSystem::TIERED, UnitTargetSystem::current());
    }
}
