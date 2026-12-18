<?php

declare(strict_types=1);

namespace App\Admin\Support;

/**
 * How a FEATURE adds a small piece to a base panel screen without the screen naming the feature. A place is a string the base
 * screen asks for; a feature registers an entry (key, owner, data) under it at boot, and a feature that is off registers nothing,
 * so the screen is exactly the base's.
 *
 * Places (the data each entry carries):
 *  - dashboard.tab         label, icon, view, portals?  a tab of the dashboard; the view is the tab's body; portals: the dashboards that draw it (['admin', 'country', ...], the key
 *                          of the portal as dashboardPortal() answers it): a tab that names none is the platform admin's only (an allow list, see availableIn())
 *  - settings.third_party  label, view, view_data, icon?, icon_family?, kit?, group?  a tab of the Third Party settings page (kit: true = the view is drawn on
 *                          the kit alone; otherwise it is wrapped in .settings-page, the old look it still wears). group? names a settings.third_party_group: the
 *                          cards of one group are ONE tab with a pill for each card (the kit's pill strip) and ONE card shown at a time, chosen by ?card=<key> (the first by
 *                          default; a card keeps its own form and saves by itself and comes back to the same card); a link to one card (?svc=tp-<card>) opens the
 *                          group's tab at that card
 *  - settings.third_party_group  label, icon?, icon_family?  the tab a group of Third Party cards is drawn in (key = the group id the cards name); a group no feature
 *                          registered is still a tab, titled by its id
 *  - settings.section      label, icon, view, order?, tab_id?, visible?, button?, kit?  a tab of the main settings page (settings_new): a menu button, the view and
 *                          its valid ?tab= name (button: false keeps the sidebar button off, the tab is reached by its menu entry or ?tab=); the view's root is `<div id="<tab_id>" class="settings-section">` and tab_id defaults to camel(key).'Settings'
 *  - pages.tab             label, icon, view, order?, visible?  a tab of the Pages screen (admin/pages) after the fixed pages' tab; label is a translation key
 *                          (shown with __()), the view is self-contained (reads App\Contracts\PageCatalog itself), visible() false draws nothing;
 *                          the tab opens at ?tab=<key>
 *  - account_settings.tab  label, view, icon?, view_data?, order?, permission?, visible?  a tab of the Account Settings page (Settings > Account Settings, after its own
 *                          "Account deletion" tab); label is a translation key, the view is the tab's body, permission? hides the tab from an admin without it (or '*'),
 *                          visible() false draws nothing; the tab opens at ?tab=<key>. The page is `x-panel.tab-page`, the same strip any page can use with its own place
 *  - dashboard.section     view, label?, icon?, order?, visible?  a statistics SECTION of the dashboard's Overview (the base's own is the users section): the view
 *                          draws it (kit stat grid, chart cards); label is a translation key (default: the key, headlined), icon a Font Awesome name; each
 *                          administrator hides and orders the sections for himself (DashboardSections)
 *  - portal.menu           portal, item, after?, order?  an entry of a feature portal's sidebar
 *                          : item is the row the portal's menu draws (PortalMenu::registerMenu) (uri, icon, title, permission?); it goes after the base item whose uri or title is `after`,
 *                          else at the end, in order (default 100). The feature that owns the screen registers it, so a server without the feature has no such entry
 *  - dashboard.card        uri, handler, ttl?, permission?, portals?, view?  a data endpoint of the dashboards, keyed by its action name; portals is an ALLOW list (a card that names none is the platform admin's only: a figure with money in it is never in a portal by omission); view: a blade
 *                          view the Users section draws at its end for the endpoint (a chart that reads it; it gets $statsBase);
 *                          handler(Request, DashboardCardScope) answers it (a JsonResponse); a server without the feature answers 404 for the URL
 *  - dashboard.stat        value  one more figure of the dashboards' stats answer (admin, tenant), keyed by the name it has in the answer; value(Closure $narrowUsers):
 *                          mixed gets the closure that narrows a query of users to the areas the dashboard shows and answers the figure
 *  - dashboard.distribution_row  label, value, order?  one more row of the rooms' distribution card (the dashboards, a country, a region), keyed by its name: label is a translation key,
 *                          value(DashboardCardScope): int the figure of the dashboard's scope, drawn in order between the card's own rows (10, 20, 30; default 100); a row that
 *                          throws is reported and left out of the card
 *  - dashboard.room_stat   value, order?, label?, icon?, href?  one more figure of the rooms' stats card (statistics/room-stats; the dashboards, a country, a region), keyed by its name in the answer
 *                          (it never replaces the card's own `audio`): value(DashboardCardScope): int the figure of the dashboard's scope, listed in order (default 100);
 *                          a figure that throws is reported and left out; the card draws a tile per figure: label a translation key (the figure's
 *                          name when none), icon a Font Awesome class, href a path inside the panel (a scheme or a host is refused: no tile link)
 *  - third_party.pusher.requirements  setting, why, enable?, order?, visible?  an App Setting a feature needs at Pusher, one row of the table in Third Party >
 *                          Pusher (after the base's own rows): setting is the name exactly as Pusher writes it (English in every language), why the translation key of
 *                          the reason, enable false = leave it off (default true), listed in order (default 100); the base lists only its own settings, so a server
 *                          without the feature has no row of it (App\Support\PusherSetup)
 *  - db.health_index       table, columns, index  an index of a feature's table that db:health-check expects (and whose usage it reports)
 *  - queue.name            name  a queue a feature's workers serve; /queue-control/{queue} may restart it (the base's own queues are listed in routes/web.php)
 *  - config.writable_key key, positive?  a configs row admin/update-configs may write (the settings forms of the features post there); positive: a
 *                          a protected value, refused unless a positive whole number
 *  - media.dir             dir  a storage folder a feature writes uploads to; the media commands (images:fix-cache-headers) walk the
 *                          base's folders and these
 *  - user_account.path    path  a user list of a feature (portal-relative: 'free-users'): a role that holds delete-<something> still cannot delete an account
 *                          through it (AdminRbacGuard); the base's own list is 'users'
 *  - grid.row_selector    path  a grid of a feature that keeps the row selector (bulk actions); the base's other grids hide it
 *  - admin_user.path      path  a screen of a feature that lists or edits panel accounts (portal-relative, prefix match: 'tenant-users'): the target-id protection and
 *                          the platform-role refusal of AdminRbacGuard apply to it as to the platform's own account screens
 *  - view_only.allow      path  a write of a feature (panel-relative, exact: 'set-preview-tenant') that a view-only account still needs to make (AdminRbacGuard)
 *  - ops.super_only       path  a maintenance URL of a feature only a platform administrator may call, read or write
 *                          (AdminRbacGuard)
 *  - csrf.except          path  a POST endpoint of a feature that is left out of CSRF verification (a portal's own `_handle_action_`); VerifyCsrfToken reads it
 *  - user.card_badge       badges(User): list<{src,title}>  the badges beside the name on the panel's user cards, in the order given; title is a translation key, a badge
 *                          with no picture is not drawn, none registered: no badges
 *  - user.card_marker      marker(User): ?array{src,title}  the marker (a flag, an emblem) beside the name on the panel's user cards; the first entry that answers a
 *                          picture path wins, none registered: no marker
 *  - profile.chip          label, value, order?, visible(User)?  a chip beside the figures of the admin user profile; label is a translation key, value(User):
 *                          string is the text shown, visible() false draws nothing, drawn in order (default 100)
 *  - profile.stat          label, value, order?, visible?  a figure of the stat strip of an app user's profile in the tenant and feature portals (e.g. a counter); label is a translation key, value(User): mixed is the figure, visible(User) false draws nothing, drawn in order
 *                          (default 100), four at most; none installed: no strip
 *  - profile.row           label, html, order?, visible?  a labelled row under the chips of the admin user profile (a feature draws its pictures here); label is a
 *                          translation key, html(User): string is the markup shown (the feature escapes what it prints), visible() false draws nothing, drawn in order (default 100);
 *                          plain true: the label is followed by the markup without a colon (a plain row of pictures)
 *  - profile.action        html, order?, visible?  an entry of the Actions menu of the admin user profile; html(User): string is the
 *                          whole link (the feature checks its own permission and escapes what it prints), visible(User) false draws nothing, drawn in order (default 100)
 *  - user_avatar.model    model  the model (user_id, avatar) the users' pictures live in, keyed 'model': letter-avatar:backfill and images:optimize read it; none installed: no user pictures
 *  - appearance.section   view, order?, visible?  a block of the App Appearance form (Settings > App Appearance), drawn inside its form so it saves with it (a feature draws its
 *                          picker here); the view gets $settings; its select can name `data-preset-select` and carry a `data-preset-defaults` JSON
 *                          (look => {colors, regions}) to fill the colour fields when picked
 *  - default_screen.option label, enabled, home?, order?, nav_tab?, nav_label?  a first screen of the app (its key is the stored default_screen value); enabled() says whether
 *                          to offer it; home true makes it a section of the Home tab instead of a tab of its own;
 *                          listed in order (default 100)
 *  - menu.row_gate        visible  the sidebar row whose uri is the key is drawn only while visible(): bool is true (a feature's own switch)
 *  - menu.row_badge       count  the sidebar row whose uri is the key shows count(): int next to its title when it is above zero (99+ above 99); the menu is drawn
 *                          on every panel page, so count() answers from a cache the feature keeps (never a query per request); none registered: the row is drawn as before
 *  - header.left | header.flag | header.bell | header.script   view, visible?  a piece of the panel header (after the sidebar toggle, before
 *                          the right-hand menu, in the bell list, after the user menu, and the script/style at the end of the header); the view is drawn
 *                          by resources/views/vendor/admin/partials/header-slot.blade.php, and visible() false draws nothing
 *  - reward.screen        (key = the permission_name of a reward form's screen; data [])  a screen whose form may open the badge picker
 *                          whoever may create or edit it may open the picker from it; none registered: the picker is refused as "not rendered by any screen"
 *  - badges.event_source  (key = the receive_type the feature writes)  label, prize_event_type  a source of event badges: label is a translation key, prize_event_type its type in
 *                          event_badges.current; none registered: no event source
 *
 * A key is registered once per place: another owner taking it is a LogicException, the same owner again replaces quietly.
 */
final class PanelSlots
{
    /** @var array<string,array<string,array{owner:string,data:array<string,mixed>}>> */
    private static array $slots = [];

    /** @param array<string,mixed> $data */
    public static function register(string $place, string $key, string $owner, array $data): void
    {
        // a dashboard data endpoint answers admins over HTTP: one registered without the permission that opens it would answer anyone
        // who can reach the panel so it is refused at registration
        if ($place === 'dashboard.card' && (! isset($data['permission']) || ! is_string($data['permission']) || trim($data['permission']) === '')) {
            throw new \InvalidArgumentException("panel slot {$place}:{$key} ('{$owner}') names no permission");
        }
        if (in_array($place, ['dashboard.card', 'dashboard.tab'], true) && array_key_exists('portals', $data)
            && (! is_array($data['portals']) || $data['portals'] === [] || array_filter($data['portals'], fn ($p) => ! is_string($p) || $p === ''))) {
            throw new \InvalidArgumentException("panel slot {$place}:{$key} ('{$owner}') names portals that are not a non-empty list of portal keys");
        }
        $taken = self::$slots[$place][$key]['owner'] ?? null;
        if ($taken !== null && $taken !== $owner) {
            throw new \LogicException("panel slot {$place}:{$key} is already registered by '{$taken}' (second registration by '{$owner}')");
        }
        self::$slots[$place][$key] = ['owner' => $owner, 'data' => $data];
    }

    /**
     * Whether a dashboard.card / dashboard.tab entry is drawn in a portal: its `portals` is an allow list, and an entry with none is the platform admin's only.
     * The default is closed on purpose: a figure a feature adds reaches a country, a region or a tenant only when the feature says so.
     *
     * @param  array<string,mixed>  $data
     */
    public static function availableIn(array $data, string $portal): bool
    {
        return in_array($portal, $data['portals'] ?? ['admin'], true);
    }

    /** @return array<string,array<string,mixed>> key => data, in registration order */
    public static function all(string $place): array
    {
        return array_map(fn ($s) => $s['data'], array_filter(self::$slots[$place] ?? [], fn ($s) => \App\Support\FeatureSwitch::ownerOn($s['owner'])));
    }

    /** @return array<string,mixed>|null */
    public static function get(string $place, string $key): ?array
    {
        $slot = self::$slots[$place][$key] ?? null;

        return $slot !== null && \App\Support\FeatureSwitch::ownerOn($slot['owner']) ? $slot['data'] : null;
    }

    /** the feature that registered this entry (null = none), whether or not it is switched on */
    public static function ownerOf(string $place, string $key): ?string
    {
        return self::$slots[$place][$key]['owner'] ?? null;
    }

    /** test seam: take one entry back out (a test that registered its own must not leave it for the next) */
    public static function forget(string $place, string $key): void
    {
        unset(self::$slots[$place][$key]);
    }

    /** test seam */
    public static function flush(): void
    {
        self::$slots = [];
    }
}
