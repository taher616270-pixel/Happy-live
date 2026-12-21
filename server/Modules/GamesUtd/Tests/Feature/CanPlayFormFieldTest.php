<?php

namespace Modules\GamesUtd\Tests\Feature;

use App\Admin\Support\PanelSlots;
use App\Admin\Support\UserFormFields;
use Modules\GamesUtd\Admin\Support\CanPlayFormField;
use Tests\TestCase;

/** The "can play" switch is the games' own field of the user forms, absent from the base's forms. */
final class CanPlayFormFieldTest extends TestCase
{
    public function test_the_games_register_the_switch_for_the_forms_that_had_it(): void
    {
        $entry = PanelSlots::get(UserFormFields::PLACE, 'can_play');

        $this->assertNotNull($entry, 'the games did not register the can_play field');
        $this->assertEqualsCanonicalizing(['shared-users', 'agency-users'], $entry['screens']);
        $this->assertIsCallable($entry['apply']);
    }

    public function test_creating_draws_the_switch_off_the_rule_and_editing_draws_what_the_user_sees(): void
    {
        $field = \Mockery::mock();
        $field->shouldReceive('default')->once()->with(0)->andReturnSelf();
        $field->shouldReceive('states')->once()->andReturnSelf();
        $form = \Mockery::mock(\Encore\Admin\Form::class);
        $form->shouldReceive('isCreating')->andReturn(true);
        $form->shouldReceive('switch')->once()->with('can_play', \Mockery::any())->andReturn($field);

        CanPlayFormField::apply($form);

        $editField = \Mockery::mock();
        $editField->shouldReceive('value')->once()->andReturnUsing(function ($closure) use ($editField) {
            $this->assertContains($closure(), ['on', 'off']);

            return $editField;
        });
        $editField->shouldReceive('states')->once()->andReturnSelf();
        $edit = \Mockery::mock(\Encore\Admin\Form::class);
        $edit->shouldReceive('isCreating')->andReturn(false);
        $edit->shouldReceive('isEditing')->andReturn(true);
        $edit->shouldReceive('model')->andReturn(\App\Models\User::factory()->create());
        $edit->shouldReceive('switch')->once()->with('can_play', \Mockery::any())->andReturn($editField);

        CanPlayFormField::apply($edit);
    }

    public function test_the_base_forms_no_longer_name_the_switch(): void
    {
        $this->assertStringNotContainsString('can_play', (string) file_get_contents(app_path('Classes/UserHandling.php')));
        $this->assertStringNotContainsString('GamesAccess', (string) file_get_contents(app_path('Classes/UserHandling.php')));
        $this->assertFileDoesNotExist(app_path('Contracts/GamesAccess.php'));
    }

    /** The agencies' user screens are read where that feature is installed. */
    #[\PHPUnit\Framework\Attributes\Group('needs:AgencyApp')]
    public function test_the_agencies_user_forms_no_longer_name_the_switch(): void
    {
        foreach (['Modules/AgencyApp/Http/Controllers/Admin/Concerns/SharedUserListScreen.php', 'Modules/AgencyApp/Http/Controllers/Admin/Concerns/AgencyUserPortalTrait.php'] as $file) {
            $this->assertStringNotContainsString('can_play', (string) file_get_contents(base_path($file)), $file);
            $this->assertStringNotContainsString('GamesAccess', (string) file_get_contents(base_path($file)), $file);
        }
    }
}
