<?php

namespace Modules\Family\Database\Factories;

use Modules\Family\Entities\FamilyUser;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\Modules\Family\Entities\FamilyUser>
 */
class FamilyUserFactory extends Factory
{
    protected $model = FamilyUser::class;

    /**
     * Define the model's default state.
     *
     * family_user.user_id and family_user.family_id are both NOT NULL with no default. family_id is built through
     * FamilyFactory because Modules\Family\Entities\Family does not use HasFactory. A caller that already has a
     * family passes family_id and no extra row is created.
     *
     * @return array
     */
    public function definition()
    {
        return [
            'user_id' => User::factory(),
            'family_id' => FamilyFactory::new(),
            'user_type' => 0,
            'status' => 1,
        ];
    }
}
