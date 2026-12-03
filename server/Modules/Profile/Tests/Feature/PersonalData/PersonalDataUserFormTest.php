<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature\PersonalData;

use App\Admin\Support\PanelSlots;
use App\Admin\Support\UserFormFields;
use App\Models\User;
use Encore\Admin\Form;
use Tests\TestCase;

/** The admin user forms draw the date of birth of the profile row, through the empty place users.form_field. */
class PersonalDataUserFormTest extends TestCase
{
    private function columns(string $screen): array
    {
        $form = new Form(new User());
        app(UserFormFields::class)->apply($form, $screen);

        return $form->builder()->fields()->map(fn ($field) => $field->column())->all();
    }

    public function test_the_users_and_portal_users_forms_have_the_date_of_birth(): void
    {
        foreach (['users', 'portal-users'] as $screen) {
            $columns = $this->columns($screen);
            foreach (['profile.birthday'] as $field) {
                $this->assertContains($field, $columns, "{$screen} lacks {$field}");
            }
        }
    }

    public function test_a_screen_the_entry_does_not_list_does_not_draw_them(): void
    {
        $this->assertNotContains('profile.birthday', $this->columns('shared-users'));
        $this->assertContains('users', PanelSlots::get('users.form_field', 'profile')['screens']);
    }
}
