<?php

namespace App\Admin\Support;

/**
 * What the App Appearance settings tab (resources/views/admin/settings/app.blade.php) offers: the bottom bar's tabs. Data, not markup: the view
 * draws it with the kit and the app reads what the form saves (SettingsController@updateAppConfig). The app's colours are Settings > App colors.
 */
final class AppAppearanceOptions
{
    /**
     * The tabs of the app's bottom bar that have an icon to set: only a screen an installed feature registers (PanelSlots 'default_screen.option',
     * the same list the first-screen setting offers) has its tab here, and the profile tab (the base's own) only when some tab does. The numbers
     * are the app's fixed slots. A base with no feature has none, and the page says so.
     *
     * @return array<int, string> slot => label
     */
    public static function navTabs(): array
    {
        // the screen a feature registers says which bottom-bar slot it sits in (nav_tab) and the name of that slot (nav_label, a translation key)
        $tabs = [];
        // the one with the smallest `order` takes a slot two features share, whichever registered first (the same order the first-screen setting lists them in)
        $options = PanelSlots::all('default_screen.option');
        uasort($options, fn (array $a, array $b) => ($a['order'] ?? 100) <=> ($b['order'] ?? 100));
        foreach ($options as $option) {
            if (isset($option['nav_tab']) && ($option['enabled'])()) {
                $tabs[(int) $option['nav_tab']] ??= __($option['nav_label'] ?? $option['label']);
            }
        }
        ksort($tabs);
        if ($tabs !== []) {
            $tabs[5] = __('Profile screen');
        }

        return $tabs;
    }
}
