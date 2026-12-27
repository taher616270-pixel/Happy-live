<?php

namespace Modules\AgencyApp\Tests\Feature\Models;

use App\Models\User;
use App\Support\UserExtensions;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Entities\AdditionalInfo;
use Modules\AgencyApp\Entities\AgencyUserJob;
use Tests\TestCase;

/**
 * wave5 W5-3a (2): the agency relations of a user are registered by AgencyApp (User::resolveRelationUsing and one
 * UserExtensions attribute) under the names the screens already call, and User.php no longer declares or imports them.
 * The eager-load and withCount paths are the risk of a resolver (it is registered after the model class is loaded), so they
 * are run for real here.
 */
class UserAgencyRelationsComeFromAgenciesTest extends TestCase
{
    use DatabaseTransactions;

    private const MOVED = ['agencyUserJob', 'additionalInfo', 'agencyAdmins', 'agencyJobs', 'getIsAdminInAgencyAttribute'];

    private function appUser(): User
    {
        $id = (int) DB::table('users')->insertGetId([
            'name' => 'qa-w53a-' . uniqid(), 'uid' => random_int(10000000, 99999999), 'is_super_admin' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::findOrFail($id);
    }

    private function job(User $user, ?string $type): int
    {
        return (int) DB::table('agency_user_jobs')->insertGetId(['agency_id' => 1, 'user_id' => $user->id, 'type' => $type, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_user_no_longer_declares_or_imports_the_agency_members(): void
    {
        $class = new \ReflectionClass(User::class);
        foreach (self::MOVED as $method) {
            $this->assertFalse($class->hasMethod($method), "User still declares {$method}()");
        }

        $source = (string) file_get_contents(base_path('app/Models/User.php'));
        $this->assertStringNotContainsString('AgencyUserJob', $source);
        $this->assertStringNotContainsString('AdditionalInfo', $source);
    }

    public function test_the_relations_resolve_with_the_old_shapes(): void
    {
        $user = $this->appUser();

        $this->assertInstanceOf(HasOne::class, $user->agencyUserJob());
        $this->assertSame('user_id', $user->agencyUserJob()->getForeignKeyName());
        $this->assertInstanceOf(HasMany::class, $user->agencyJobs());
        $this->assertInstanceOf(HasMany::class, $user->additionalInfo());
        $this->assertInstanceOf(HasOne::class, $user->agencyAdmins());
        $this->assertSame(AgencyUserJob::class, get_class($user->agencyJobs()->getRelated()));
        $this->assertSame(AdditionalInfo::class, get_class($user->additionalInfo()->getRelated()));
        $this->assertContains('requestManger', $user->agencyAdmins()->getBindings(), 'agencyAdmins keeps its requestManger filter');
    }

    public function test_eager_loading_and_the_property_form_work_after_boot(): void
    {
        $user = $this->appUser();
        $jobId = $this->job($user, 'requestManger');

        $eager = User::with('agencyUserJob', 'agencyJobs', 'agencyAdmins', 'additionalInfo')->findOrFail($user->id);

        $this->assertTrue($eager->relationLoaded('agencyUserJob'));
        $this->assertSame($jobId, (int) $eager->agencyUserJob->id);
        $this->assertCount(1, $eager->agencyJobs);
        $this->assertSame($jobId, (int) $eager->agencyAdmins->id);
        $this->assertCount(0, $eager->additionalInfo);
        $this->assertSame(1, User::withCount('agencyJobs')->findOrFail($user->id)->agency_jobs_count);
    }

    public function test_is_admin_in_agency_is_an_attribute_registered_by_agencies(): void
    {
        $this->assertSame('agencies', UserExtensions::registered()['attributes']['is_admin_in_agency'] ?? null);

        $plain = $this->appUser();
        $manager = $this->appUser();
        $this->job($plain, 'operator');
        $this->job($manager, 'requestManger');

        $this->assertFalse($plain->is_admin_in_agency);
        $this->assertTrue($manager->is_admin_in_agency);
    }
}
