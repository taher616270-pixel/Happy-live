<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * An image over the upload limit on POST /api/create-agency: the media service refuses it with a ValidationException since Basma's
 * 725129b108 (it was a plain \Exception), and the agency API's failure filter showed only a plain \Exception's words - the applicant was
 * told "something went wrong" instead of the size. The filter is SafeRefusal::message now (Salim 11-17): the size's words, the same 407.
 */
class AgencyRequestImageOverTheLimitTest extends RegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['additional_infos', 'users_joined_agencies'] as $table) {
            if (! Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing.");
            }
        }
        Storage::fake(\App\Helpers\Common::webDisk());
    }

    private function applicant(): User
    {
        $user = $this->makeUser(['is_bd' => 0, 'agency_id' => null]);
        $user->forceFill(['uid' => $user->id])->save();

        return $user;
    }

    public function test_an_image_over_the_limit_is_refused_with_the_size_and_nothing_is_written(): void
    {
        $user = $this->applicant();
        $token = $user->createToken('qa')->plainTextToken;
        Cache::forget('latest_token_id_' . $user->id);
        $agencies = DB::table('agencies')->count();

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)->post('/api/create-agency', [
            'name' => 'QA Agency', 'phone' => '01000000000', 'apps' => 'meow', 'salary' => 500, 'host' => 20, 'country' => 'Egypt',
            'face_image' => UploadedFile::fake()->image('face.jpg')->size(11 * 1024),
            'back_image' => UploadedFile::fake()->image('back.jpg'),
        ]);

        $response->assertStatus(407);
        $this->assertFalse((bool) $response->json('success'));
        $this->assertSame(__('File size exceeds maximum allowed size of :max', ['max' => '10MB']), $response->json('message'));
        $this->assertNotSame(__('api_responses.something_went_wrong'), $response->json('message'));
        $this->assertSame($agencies, DB::table('agencies')->count(), 'the request was not written');
        $this->assertSame(0, (int) DB::table('agencies')->where('app_owner_id', $user->id)->count());
    }
}
