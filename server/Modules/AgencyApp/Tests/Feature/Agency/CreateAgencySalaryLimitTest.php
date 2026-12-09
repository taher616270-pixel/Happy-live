<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature\Agency;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

/**
 * Adam 11-17: the agency form's expected earnings (additional_infos.salary) is an INT; a figure past 2,147,483,647 used to pass the validation and
 * fail on the insert (500). It is refused by the validation (422), naming the field, before anything is written.
 */
final class CreateAgencySalaryLimitTest extends AgencyRegressionTestCase
{
    private function apply(array $fields)
    {
        Cache::forever('host_agency', 1);
        $user = $this->makeUser(['is_bd' => 0]);
        Sanctum::actingAs($user);

        return [$user, $this->post('/api/create-agency', $fields + [
            'name' => 'QA salary limit',
            'phone' => '01000000000',
            'face_image' => UploadedFile::fake()->image('face.png', 20, 20),
            'back_image' => UploadedFile::fake()->image('back.png', 20, 20),
            'host' => 1,
        ], ['Accept' => 'application/json'])];
    }

    public function test_an_expected_earning_past_the_int_is_refused_by_the_validation_not_the_database(): void
    {
        [$user, $response] = $this->apply(['apps' => 'x', 'salary' => '3000000000']);

        $this->assertSame(422, $response->getStatusCode(), $response->getContent());
        $this->assertStringContainsString('salary', $response->getContent());
        $this->assertFalse(DB::table('agencies')->where('app_owner_id', $user->id)->exists(), 'nothing is written');
    }

    public function test_the_largest_int_is_not_refused_for_its_size(): void
    {
        // the applications field is left out so the form is refused for it alone: the salary itself passes
        [, $response] = $this->apply(['salary' => '2147483647']);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertStringContainsString('apps', $response->getContent());
        $this->assertStringNotContainsString('salary', $response->getContent());
    }
}
