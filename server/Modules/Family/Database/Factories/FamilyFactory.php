<?php

namespace Modules\Family\Database\Factories;

use Modules\Family\Entities\Family;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\Modules\Family\Entities\Family>
 *
 * Modules\Family\Entities\Family does not use HasFactory, so this class is reached as FamilyFactory::new(), never as
 * Family::factory().
 *
 * Only the NOT NULL columns are filled (families.name, families.user_id; current_level_id and total_diamond default
 * to 0): anything else a test needs, the test passes. FamilyUserFactory builds its family through it.
 */
class FamilyFactory extends Factory
{
    protected $model = Family::class;

    public function definition(): array
    {
        return [
            'name' => $this->faker->company(),
            'user_id' => User::factory(),
        ];
    }
}
