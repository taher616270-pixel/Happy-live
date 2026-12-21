<?php

namespace Modules\GamesUtd\Tests\Feature\Admin;

use Modules\AgencyApp\Http\Controllers\Admin\AgencyController as AdminAgencyController;
use Modules\Gifts\Http\Controllers\Web\GiftController;
use App\Models\Admin;
use Encore\Admin\Form;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * laravel-admin skips the rules of a field that is not in the request, so a create that sends no fields would pass
 * `required` and insert empty columns. The guard (App\Admin\Support\RequiredOnCreate, attached to every Form) refuses
 * a create when a required field is absent or blank. Updates, and so the inline switches, are untouched.
 */
class RequiredFieldsAreRequiredOnCreateTest extends TestCase
{
    use ActsInThePanel;

    #[\PHPUnit\Framework\Attributes\Group('needs:AdminPositions')]
    #[\PHPUnit\Framework\Attributes\Group('needs:PaymentGateways')]
    #[\PHPUnit\Framework\Attributes\Group('needs:AgencyApp')]
    public function test_an_empty_post_creates_no_shipping_agency(): void
    {
        $this->requireFeatures('AdminPositions', 'PaymentGateways', 'AgencyApp');
        $country = DB::table('countries')->insertGetId(['name' => 'country-' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        $this->login('admin');
        $before = (int) DB::table('agencies')->max('id');

        $response = $this->postStore('/admin/charge-agencies', [], fn () => app(\Modules\AgencyApp\Http\Controllers\Admin\AppearChargerAgencyController::class)->store());

        $this->assertRefusedWithErrorsOn(['app_owner_id', 'name'], $response, 'agencies', $before);
    }

    #[\PHPUnit\Framework\Attributes\Group('needs:AgencyApp')]
    public function test_an_empty_post_creates_no_host_agency(): void
    {
        $this->requireFeatures('AgencyApp');
        $this->login('admin');
        $before = (int) DB::table('agencies')->max('id');

        $response = $this->postStore('/admin/agencies', [], fn () => app(AdminAgencyController::class)->store());

        $this->assertRefusedWithErrorsOn(['bd_id', 'app_owner_id', 'name'], $response, 'agencies', $before);
    }

    #[\PHPUnit\Framework\Attributes\Group('needs:Gifts')]
    public function test_an_empty_post_creates_no_gift(): void
    {
        $this->requireFeatures('Gifts');
        $this->login('admin');
        $before = (int) DB::table('gifts')->max('id');

        $response = $this->postStore('/admin/gifts', [], fn () => app(GiftController::class)->store());

        // The gift form asks for the name and the price only.
        $this->assertRefusedWithErrorsOn(['name', 'price'], $response, 'gifts', $before);
    }

    // The target page refuses a blank threshold itself
    // (AgencyTargetSettingsPageTest::test_thresholds_must_grow_and_amounts_must_be_money).

    /** An empty file input arrives as a present key with no file. */
    #[\PHPUnit\Framework\Attributes\Group('needs:VoiceRooms')]
    public function test_an_empty_required_file_input_creates_no_charisma_level(): void
    {
        $this->requireFeatures('VoiceRooms');
        $this->login('admin');
        $before = (int) DB::table('charisma_levels')->max('id');
        $level = random_int(900000, 999999);

        $request = \Illuminate\Http\Request::create('/admin/charisma-levels', 'POST', ['level' => (string) $level, 'points' => (string) $level], [], [
            'image' => ['name' => '', 'type' => '', 'tmp_name' => '', 'error' => UPLOAD_ERR_NO_FILE, 'size' => 0],
        ]);
        $this->assertTrue(array_key_exists('image', $request->all()), 'precondition: the empty file input is a present key');
        $request->setRouteResolver(fn () => Route::getRoutes()->match($request));
        app()->instance('request', $request);

        try {
            $response = app(\Modules\VoiceRooms\Charisma\Admin\CharismaLevelController::class)->store();
        } catch (\Throwable $e) {
            $response = $e;
        }

        $this->assertRefusedWithErrorsOn(['image'], $response, 'charisma_levels', $before);
    }

    /** An untouched multiple select posts its hidden `col[]=`, i.e. [null]. */
    public function test_an_untouched_required_multiple_select_is_blank(): void
    {
        $this->login('admin');
        app()->instance('request', \Illuminate\Http\Request::create('/admin/questions', 'POST'));

        $form = new Form(new class extends \Illuminate\Database\Eloquent\Model { protected $table = 'questions'; });
        $form->multipleSelect('tags', 'tags')->options(['a' => 'a'])->required();

        $blank = $form->validationMessages(['tags' => [null]]);
        $this->assertTrue($blank && $blank->has('tags'), 'a [null] multiple select must fail required');

        $chosen = $form->validationMessages(['tags' => [null, 'a']]);
        $this->assertTrue(!$chosen || !$chosen->has('tags'), 'a chosen option must pass');
    }

    /** A field's own `required` message survives the create guard, and stays on that field. */
    public function test_a_fields_custom_required_message_is_kept_on_create(): void
    {
        $this->login('admin');
        app()->instance('request', \Illuminate\Http\Request::create('/admin/questions', 'POST'));

        $form = new Form(new class extends \Illuminate\Database\Eloquent\Model { protected $table = 'questions'; });
        $form->text('question', 'question')->rules('required', ['required' => 'a message of its own']);
        $form->text('answer', 'answer')->required();

        $bag = $form->validationMessages([]);

        $this->assertNotFalse($bag);
        $this->assertSame(['a message of its own'], $bag->get('question'));
        $this->assertTrue($bag->has('answer'));
        $this->assertNotContains('a message of its own', $bag->get('answer'));
    }

    /**
     * One column may be the parent in two branches. Each group is judged by the field that opened it, not by the
     * first field of that column.
     */
    public function test_a_column_that_is_a_parent_in_two_branches_is_judged_per_branch(): void
    {
        $this->login('admin');
        app()->instance('request', \Illuminate\Http\Request::create('/admin/questions', 'POST'));

        $form = new Form(new class extends \Illuminate\Database\Eloquent\Model { protected $table = 'questions'; });
        $form->select('kind', 'kind')->options(['a' => 'a', 'b' => 'b'])
            ->when('a', function (Form $form) {
                $form->select('sub', 'sub')->options(['x' => 'x', 'y' => 'y'])
                    ->when('x', fn (Form $form) => $form->text('ax', 'ax')->rules('required'))
                    ->when('y', fn (Form $form) => $form->text('ay', 'ay')->rules('required'));
            })
            ->when('b', function (Form $form) {
                $form->select('sub', 'sub')->options(['y' => 'y'])
                    ->when('y', fn (Form $form) => $form->text('by', 'by')->rules('required'));
            });

        $cases = [
            [['kind' => 'b', 'sub' => 'y'], ['by']],
            [['kind' => 'a', 'sub' => 'y'], ['ay']],
            [['kind' => 'a', 'sub' => 'x'], ['ax']],
            [['kind' => 'b', 'sub' => 'x'], []],
        ];
        foreach ($cases as [$input, $expected]) {
            $this->assertSame($expected, \App\Admin\Support\RequiredOnCreate::mandatoryColumns($form, $input), json_encode($input));

            $bag = $form->validationMessages($input);
            foreach (['ax', 'ay', 'by'] as $column) {
                $this->assertSame(
                    in_array($column, $expected, true),
                    $bag !== false && $bag->has($column),
                    json_encode($input) . " error on {$column}"
                );
            }
        }
    }

    /** A chosen file satisfies `required`. */
    #[\PHPUnit\Framework\Attributes\Group('needs:VoiceRooms')]
    public function test_an_uploaded_file_satisfies_a_required_file_field(): void
    {
        $this->requireFeatures('VoiceRooms');
        $this->login('admin');
        \Illuminate\Support\Facades\Storage::fake(config('admin.upload.disk'));
        $level = random_int(900000, 999999);

        $request = \Illuminate\Http\Request::create('/admin/charisma-levels', 'POST', ['level' => (string) $level, 'points' => (string) $level], [], [
            'image' => \Illuminate\Http\UploadedFile::fake()->image('badge.png'),
        ]);
        $request->setRouteResolver(fn () => Route::getRoutes()->match($request));
        app()->instance('request', $request);

        $form = (new \ReflectionMethod(\Modules\VoiceRooms\Charisma\Admin\CharismaLevelController::class, 'form'))->invoke(app(\Modules\VoiceRooms\Charisma\Admin\CharismaLevelController::class));
        $messages = $form->validationMessages($request->all());
        $this->assertTrue(!$messages || !$messages->has('image'), 'an uploaded file must pass: ' . json_encode($messages ? $messages->toArray() : []));

        app(\Modules\VoiceRooms\Charisma\Admin\CharismaLevelController::class)->store();

        $this->assertTrue(DB::table('charisma_levels')->where('level', $level)->whereNotNull('image')->exists());
    }

    /** A complete create still goes through. */
    #[\PHPUnit\Framework\Attributes\Group('needs:AdminPositions')]
    #[\PHPUnit\Framework\Attributes\Group('needs:PaymentGateways')]
    #[\PHPUnit\Framework\Attributes\Group('needs:AgencyApp')]
    public function test_a_complete_shipping_agency_create_still_saves(): void
    {
        $this->requireFeatures('AdminPositions', 'PaymentGateways', 'AgencyApp');
        $country = DB::table('countries')->insertGetId(['name' => 'country-' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        $this->login('admin');
        $owner = DB::table('users')->insertGetId(['name' => 'owner-' . uniqid(), 'uid' => random_int(1000000, 9999999), 'country_id' => $country, 'created_at' => now(), 'updated_at' => now()]);
        $name = 'agency-' . uniqid();

        $this->postStore('/admin/charge-agencies', ['app_owner_id' => (string) $owner, 'name' => $name], fn () => app(\Modules\AgencyApp\Http\Controllers\Admin\AppearChargerAgencyController::class)->store());

        $this->assertTrue(DB::table('agencies')->where('name', $name)->where('app_owner_id', $owner)->exists());
    }

    /** An update that sends one column (the inline switch) is not a create. */
    #[\PHPUnit\Framework\Attributes\Group('needs:AdminPositions')]
    #[\PHPUnit\Framework\Attributes\Group('needs:PaymentGateways')]
    #[\PHPUnit\Framework\Attributes\Group('needs:AgencyApp')]
    public function test_an_inline_update_is_not_held_to_create_requirements(): void
    {
        $this->requireFeatures('AdminPositions', 'PaymentGateways', 'AgencyApp');
        $country = DB::table('countries')->insertGetId(['name' => 'country-' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        // A country or region account only reads the charge agencies: the inline switch is the platform admin's.
        $this->login('admin');
        $owner = DB::table('users')->insertGetId(['name' => 'owner-' . uniqid(), 'uid' => random_int(1000000, 9999999), 'country_id' => $country, 'created_at' => now(), 'updated_at' => now()]);
        $id = DB::table('agencies')->insertGetId(['name' => 'agency-inline', 'type' => 2, 'coins' => 0, 'is_frozen' => 0, 'status' => 1, 'app_owner_id' => $owner, 'country_id' => $country, 'created_at' => now(), 'updated_at' => now()]);

        $request = \Illuminate\Http\Request::create('/admin/charge-agencies/' . $id, 'PUT', ['is_frozen' => '1', '_edit_inline' => 'true']);
        $request->setRouteResolver(fn () => Route::getRoutes()->match($request));
        app()->instance('request', $request);
        app(\Modules\AgencyApp\Http\Controllers\Admin\AppearChargerAgencyController::class)->update($id);

        $this->assertSame(1, (int) DB::table('agencies')->where('id', $id)->value('is_frozen'));
    }
}
