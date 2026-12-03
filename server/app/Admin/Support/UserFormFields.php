<?php

declare(strict_types=1);

namespace App\Admin\Support;

use Encore\Admin\Form;

/**
 * The fields a FEATURE adds to the panel's user form (admin users, scoped portal users) without the form naming the feature:
 * the empty place PanelSlots 'users.form_field'. A feature registers an entry from its provider; a feature that is not installed
 * registers nothing, so the form has exactly the base's fields.
 *
 *   PanelSlots::register('users.form_field', 'hobby', 'some_feature', [
 *       'apply' => function (Form $form, string $screen): void {
 *           $form->text('hobby', __('Hobby'))->updateRules(['nullable', 'max:40']);
 *       },
 *       'screens' => ['users', 'portal-users'],
 *       'order' => 40,
 *   ]);
 *
 * and the form draws them with one line: `app(UserFormFields::class)->apply($form, 'users');`
 *
 * The edit form of a user has a fixed order of sections (SECTIONS), so an add-on's field enters at its place and not at the end:
 *   media (the picture, in the narrow column at the start of the form) -> identity (the name, then what says who he is: the bio) ->
 *   contact (the email, then the way to reach him / find him: a number, a phone) -> security (the password) -> details (the default
 *   section: the gender and the rest) -> profile (the pictures and the long things, last).
 * An entry says its place with `'section' => 'contact'` and its `order` inside it; an entry with no section is in `details`.
 *
 * Entry data: apply(Form, screen) draws the field(s) on the form it is given, and may hook that form's saving / saved events for what is
 * not a users column; screens lists the forms that show it (an entry for no form is not drawn); order is the position among the
 * features' fields (default 100). The base draws the fields it owns first and these after them.
 */
final class UserFormFields
{
    public const PLACE = 'users.form_field';

    /** the sections of the user edit form, top to bottom; `media` is the narrow column of its own */
    public const SECTIONS = ['media', 'identity', 'contact', 'security', 'details', 'profile'];

    /** the entries of this screen: by section (SECTIONS order), then by `order` */
    private function entries(string $screen): array
    {
        $entries = array_filter(PanelSlots::all(self::PLACE), fn (array $e) => in_array($screen, (array) ($e['screens'] ?? []), true));
        $rank = fn (array $e): int => (int) array_search($e['section'] ?? 'details', self::SECTIONS, true);
        uasort($entries, fn (array $a, array $b) => [$rank($a), (int) ($a['order'] ?? 100)] <=> [$rank($b), (int) ($b['order'] ?? 100)]);

        return $entries;
    }

    public function apply(Form $form, string $screen): void
    {
        foreach ($this->entries($screen) as $entry) {
            ($entry['apply'])($form, $screen);
        }
    }

    /**
     * The whole form in the fixed order: the base's own fields (`$base`: section => fn (Form): void) and the add-ons' entries of each section after them.
     * The `media` section is the narrow column at the start; everything else is the wide one. No media field, one column.
     *
     * @param array<string, callable> $base
     */
    public function layout(Form $form, string $screen, array $base): void
    {
        $entries = $this->entries($screen);
        $draw = function (Form $f, array $sections) use ($entries, $base, $screen): void {
            foreach ($sections as $section) {
                isset($base[$section]) && $base[$section]($f);
                foreach ($entries as $entry) {
                    if (($entry['section'] ?? 'details') === $section) {
                        ($entry['apply'])($f, $screen);
                    }
                }
            }
        };
        $rest = array_values(array_diff(self::SECTIONS, ['media']));
        $hasMedia = isset($base['media']) || array_filter($entries, fn (array $e) => ($e['section'] ?? 'details') === 'media') !== [];
        if (! $hasMedia) {
            $draw($form, $rest);

            return;
        }
        $form->column(4, fn (Form $f) => $draw($f, ['media']));
        $form->column(8, fn (Form $f) => $draw($f, $rest));
    }
}
