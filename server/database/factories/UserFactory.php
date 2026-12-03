<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class UserFactory extends Factory
{

    protected $model = User::class;

    /**
     * users.email is UNIQUE and is a login
     * identifier.
     *
     * faker's unique() does NOT protect them. Its memory lives on the
     * Faker\Generator that Laravel binds into the container, and the container
     * is rebuilt for every test (refreshApplication), while the rows it has to
     * stay clear of survive in the database for the whole chunk. So
     * unique()->safeEmail() only ever guarantees uniqueness inside one test.
     *
     * Measured: two full runs of the same chunk, two different
     * addresses, two different tests, same key:
     *   the chunk-port logs
     *     1062 Duplicate entry 'pratke@example.org'  for key users_email_unique
     *   the chunk-port logs
     *     1062 Duplicate entry 'myriam69@example.org' for key users_email_unique
     * A red that names a different victim every run is not a product failure;
     * it is this factory.
     *
     * Widening the pool is the wrong fix - it only moves the odds. safeEmail()
     * measured 359 collisions in 20,000 draws (effective pool ~5.6e5), so at a
     * few thousand users per run a birthday collision is expected, not rare.
     * The value has to be unique BY CONSTRUCTION instead:
     *   - getmypid() separates the seven chunk processes from each other,
     *   - the counter separates every row made inside one process,
     *   - the random tail covers a pid the OS hands out again to a later run,
     *     which is the only way the first two can repeat.
     * Nothing here reads the database, so it costs no query and cannot be
     * defeated by rows that a previous chunk left behind.
     */
    private static int $identifierSequence = 0;

    private static function uniqueIdentifierDigits(): string
    {
        return getmypid()
            . str_pad((string) ++self::$identifierSequence, 6, '0', STR_PAD_LEFT)
            . str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    /**
     * Define the model's default state.
     *
     * @return array
     */
    public function definition()
    {
        $identifier = self::uniqueIdentifierDigits();

        return [
            'name' => $this->faker->name(),
            'email' => 'user' . $identifier . '@example.net',
            'email_verified_at' => now(),
            'password' => '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', // password
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     *
     * @return \Illuminate\Database\Eloquent\Factories\Factory
     */
    public function unverified()
    {
        return $this->state(function (array $attributes) {
            return [
                'email_verified_at' => null,
            ];
        });
    }
}
