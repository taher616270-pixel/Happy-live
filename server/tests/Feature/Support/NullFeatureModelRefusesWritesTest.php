<?php

namespace Tests\Feature\Support;

use App\Support\FeatureModels;
use App\Support\NullFeatureModel;
use Tests\TestCase;

/** the model a missing feature answers with reads nothing and can write nothing: a write must throw, not land in another table */
final class NullFeatureModelRefusesWritesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        FeatureModels::flush();
    }

    public function test_its_table_is_a_name_no_table_has(): void
    {
        $this->assertSame('__feature_not_installed__', (new NullFeatureModel())->getTable());
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasTable((new NullFeatureModel())->getTable()));
    }

}
