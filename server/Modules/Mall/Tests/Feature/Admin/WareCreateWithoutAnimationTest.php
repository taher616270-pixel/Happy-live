<?php

namespace Modules\Mall\Tests\Feature\Admin;

use App\Admin\Support\MediaTypeForm;
use App\Services\Media\MediaTypeResolver;
use Illuminate\Http\RedirectResponse;
use Tests\TestCase;

/**
 * Regression: a store item with no animation file could not be created.
 *
 * WareController's saving() refused whenever the media type could not be
 * resolved — and on CREATE with no svga uploaded there is nothing to resolve
 * from (no file, no posted type, no stored one). The refusal was a
 * flash + redirect, which the pjax form submit swallows: the admin filled the
 * whole form, pressed save, and the page did nothing at all. The animation
 * file is optional, so that item is legitimate and must save.
 *
 * The sibling screens (WareTabController, OvipGiftTapController) already
 * scoped the same check to editing; these tests pin the rule and the fact that
 * a refusal is now visible.
 */
class WareCreateWithoutAnimationTest extends TestCase
{
    /**
     * The exact inputs of "creating an item with no animation file": nothing
     * detected, nothing posted, nothing stored. Null here is what used to
     * abort the save.
     */
    public function test_resolver_returns_null_when_there_is_no_animation_anywhere(): void
    {
        $this->assertNull(MediaTypeResolver::resolve(
            detected: null,
            posted: null,
            previous: null,
        ));
    }

    /**
     * The guard in every screen that still enforces a type must be reachable
     * only while editing. A create-time `is_null(...)` check with no
     * isEditing() beside it is the bug.
     */
    public function test_type_guards_are_scoped_to_editing(): void
    {
        $guards = [
            'Modules/Mall/Admin/Controllers/WareController.php',
            'Modules/Vip/Http/Controllers/web/OvipGiftTapController.php',
        ];

        foreach ($guards as $file) {
            $source = file_get_contents(base_path($file));

            $this->assertMatchesRegularExpression(
                '/isEditing\(\)\s*&&\s*is_null\(\$\w+\)|\$isEditing\s*&&\s*is_null\(\$\w+\)/',
                $source,
                "{$file} must only demand a media type while editing — on create the animation file is optional"
            );
        }
    }

    /**
     * A refusal has to be something the admin can actually see. The old
     * flash('show_alert') + redirect relied on a JS alert() on the next render,
     * which pjax never triggered; laravel-admin renders an `error` MessageBag
     * from the session instead (partials/alerts.blade.php).
     */
    public function test_refusal_carries_a_visible_error_bag(): void
    {
        $response = MediaTypeForm::typeRequiredResponse();

        $this->assertInstanceOf(RedirectResponse::class, $response);

        $error = $response->getSession()->get('error');
        $this->assertNotNull($error, 'the refusal must put an `error` bag in the session');
        $this->assertNotEmpty($error->get('title'));
        $this->assertNotEmpty($error->get('message'));
    }

    /**
     * The screens that stopped enforcing (or never enforced) must not carry the
     * old invisible pattern either.
     */
    public function test_no_ware_screen_still_uses_the_invisible_flash_refusal(): void
    {
        $screens = [
            'Modules/Mall/Admin/Controllers/WareController.php',
            'Modules/Vip/Http/Controllers/web/OvipGiftTapController.php',
        ];

        foreach ($screens as $file) {
            $this->assertStringNotContainsString(
                "flash('show_alert'",
                file_get_contents(base_path($file)),
                "{$file} still refuses with the flash+redirect the pjax submit swallows"
            );
        }
    }
}
