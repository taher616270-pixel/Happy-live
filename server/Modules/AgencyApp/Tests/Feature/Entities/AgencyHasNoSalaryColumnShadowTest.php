<?php

namespace Modules\AgencyApp\Tests\Feature\Entities;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Entities\Agency;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

/**
 * agencies.salary is no column (the agency's dollars are its wallet; ->salary is the wallet accessor). The entity still carried
 * a setSalaryAttribute that wrote a `salary` attribute (an INSERT/UPDATE on a column that does not exist) and listed `salary`
 * under $hidden (audit 11-11 item 5). Both are gone: reading the accessor leaves the attributes alone, and a saved agency
 * never carries a salary attribute.
 */
final class AgencyHasNoSalaryColumnShadowTest extends AgencyRegressionTestCase
{
    public function test_the_entity_has_no_salary_setter_and_hides_no_salary(): void
    {
        $this->assertFalse(method_exists(Agency::class, 'setSalaryAttribute'), 'setSalaryAttribute wrote a column that does not exist');
        $this->assertNotContains('salary', (new Agency())->getHidden());
        $this->assertFalse(Schema::hasColumn('agencies', 'salary'), 'the premise: agencies has no salary column');
    }

    public function test_reading_the_accessor_leaves_the_attributes_alone_and_the_row_saves(): void
    {
        $owner = $this->makeUser();
        $agencyId = $this->insertAgency(['app_owner_id' => $owner->id, 'type' => 1, 'country_id' => $this->sharedCountryId()]);
        $agency = Agency::query()->findOrFail($agencyId);

        $this->assertSame(0.0, (float) $agency->salary, 'no wallet: the accessor answers 0 without touching the row');
        $this->assertArrayNotHasKey('salary', $agency->getAttributes());

        $agency->name = 'QA-' . uniqid();
        $agency->save();

        $this->assertArrayNotHasKey('salary', $agency->fresh()->getAttributes());
        $this->assertSame(1, DB::table('agencies')->where('id', $agencyId)->count());
    }
}
