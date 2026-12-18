import 'package:flutter/foundation.dart' show ValueListenable;
import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/app_features.dart';
import 'package:general/src/core/base/slot_registry.dart';
import 'package:general/src/core/ui/app_feature_icon.dart';
import 'package:general/src/core/ui/app_tokens.dart';

/// The places the base offers to features (App Go contract). Each place is a
/// [SlotRegistry] of one entry type; a feature registers in its module and the
/// base draws `registry.visible()` without knowing who put what there.
///
/// Rules every place follows (see [SlotRegistry]): ordered, hidden when the
/// owning `features.<slug>` is closed, a place with no entries draws nothing.

// ───────────────────────── Home ─────────────────────────

/// [floating] is the corner button over the page (a shortcut button); [body] is a
/// block in the scroll of the home's first tab, above its list.
/// [pageHeader] is the header of a page of its own (a feature's page that wears a theme's tab row); the home headers never draw it.
enum HomeActionPlacement { header, tabBody, body, floating, pageHeader }

/// A button the home screen (and the themed home headers) shows. The base draws
/// it; the feature owns what it does. A header that wants to give an action its
/// own glyph keys it by the action's [id] (a plain text).
class HomeAction implements SlotEntry {
  const HomeAction({
    required this.id,
    required this.order,
    required this.builder,
    this.feature,
    this.placement = HomeActionPlacement.header,
    this.hiddenIn = const {},
    this.iconKey,
  });

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;
  final HomeActionPlacement placement;
  final WidgetBuilder builder;

  /// Headers (by their skin, see [homeTabSkin]) where this action is not drawn.
  final Set<String> hiddenIn;

  /// The key of this action's icon in the panel's icon list (`<feature>.home.<name>`); null for an action with no picture of its own.
  /// The panel's upload wins over a header's glyph, which wins over the bundled picture (see [AppFeatureIcon]).
  final String? iconKey;
}

/// The skin of the home tab's own header.
const String homeTabSkin = 'home_tab';

/// Draws an action's icon in the ink and size the header gives.
typedef HomeGlyphBuilder = Widget Function(Color color, double size);

final SlotRegistry<HomeAction> homeActions =
    SlotRegistry<HomeAction>('home.action');

/// Work a feature wants done once the home page is on screen and its first
/// frame has drawn (preloading its own data). The home runs these without
/// knowing which feature put them there.
class HomeShownHook implements SlotEntry {
  const HomeShownHook({
    required this.id,
    required this.order,
    required this.run,
    this.feature,
  });

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;
  final void Function(BuildContext context) run;
}

final SlotRegistry<HomeShownHook> homeShownHooks =
    SlotRegistry<HomeShownHook>('home.shown');

/// Work a feature wants done when the user pulls the home page to refresh
/// (re-fetching its own data without a loading state). The home runs these
/// without knowing which feature put them there.
class HomeRefreshHook implements SlotEntry {
  const HomeRefreshHook({
    required this.id,
    required this.order,
    required this.run,
    this.feature,
  });

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;
  final void Function() run;
}

final SlotRegistry<HomeRefreshHook> homeRefreshHooks =
    SlotRegistry<HomeRefreshHook>('home.refresh');

/// A layer a feature wraps around the whole app (inside the app's Navigator
/// surface, around its Overlay). The base folds the visible ones in [order]:
/// the lowest order is the outermost. With no feature registering one, the app
/// is drawn as is.
class AppRootWrapper implements SlotEntry {
  const AppRootWrapper({
    required this.id,
    required this.order,
    required this.wrap,
    this.feature,
  });

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;

  final Widget Function(Widget child) wrap;
}

final SlotRegistry<AppRootWrapper> appRootWrappers =
    SlotRegistry<AppRootWrapper>('app.root');

/// Wraps [child] in every visible [appRootWrappers] entry.
Widget wrapAppRoot(Widget child) {
  var out = child;
  for (final w in appRootWrappers.visible().reversed) {
    out = w.wrap(out);
  }
  return out;
}

/// How a [HomeAction] should look where it is drawn. Each home header
/// has its own ink and icon size, so the header provides this
/// and the feature's builder reads it instead of hard-coding either.
class HomeActionStyle extends InheritedWidget {
  const HomeActionStyle({
    super.key,
    required this.color,
    required this.size,
    required super.child,
    this.glyphs = const {},
    this.skin,
  });

  final Color color;
  final double size;

  /// The icon this header wants for an action id, when it has its own (the
  /// four headers draw one action four different ways). A header with no
  /// entry for an id gets the action's own icon.
  final Map<String, HomeGlyphBuilder> glyphs;

  /// Which header this is (for example [homeTabSkin]), so an action can draw
  /// itself the way that header wants.
  final String? skin;

  /// Draws the header's glyph for [actionId], or [fallback] when the header
  /// did not provide one.
  ///
  /// An action that declares an [HomeAction.iconKey] is drawn through [AppFeatureIcon]: the panel's upload wins, and the glyph
  /// (the header's, else [fallback]) stays under it until it has loaded.
  Widget glyph(String actionId, HomeGlyphBuilder fallback) {
    final drawn = glyphs[actionId] ?? fallback;
    final key = _iconKeyOf(actionId);
    if (key == null) return drawn(color, size);
    return AppFeatureIcon(iconKey: key, fallback: (_) => drawn(color, size));
  }

  static String? _iconKeyOf(String actionId) {
    for (final a in homeActions.visible()) {
      if (a.id == actionId) return a.iconKey;
    }
    return null;
  }

  /// The style in scope, or the surrounding [IconTheme] when no header
  /// provided one (so a builder never has to handle null).
  static HomeActionStyle of(BuildContext context) {
    final provided =
        context.dependOnInheritedWidgetOfExactType<HomeActionStyle>();
    if (provided != null) return provided;
    final icon = IconTheme.of(context);
    return HomeActionStyle(
      color: icon.color ?? AppRole.icon,
      size: icon.size ?? 24,
      child: const SizedBox.shrink(),
    );
  }

  @override
  bool updateShouldNotify(HomeActionStyle old) =>
      old.color != color || old.size != size || old.glyphs != glyphs || old.skin != skin;
}

// ─────────────────────── Profile / settings ───────────────────────

enum ProfileMenuPlacement { menu }

/// A way the profile page draws [profileMenuEntries] as a list of rows: the id of the look of the page `profile.me` that draws them.
/// The base names none: the feature that registers a look owns its id, and a row says where it sits in a look by that text.
extension type const ProfileMenuSkin(String id) {}

/// Where inside a skin's own rows an entry is drawn. Every skin draws
/// [standard] entries where it always drew them (after its last base row), and
/// the others at the named point. [before] and [after] name a row the
/// profile draws itself by its text id.
@immutable
class ProfileMenuSpot {
  const ProfileMenuSpot._(this._key);

  const ProfileMenuSpot.before(String rowId) : _key = 'before:$rowId';

  const ProfileMenuSpot.after(String rowId) : _key = 'after:$rowId';

  final String _key;

  static const ProfileMenuSpot standard = ProfileMenuSpot._('standard');

  /// Before every base row.
  static const ProfileMenuSpot first = ProfileMenuSpot._('first');

  /// The skin does not draw the entry as a menu row at all.
  static const ProfileMenuSpot hidden = ProfileMenuSpot._('hidden');

  @override
  bool operator ==(Object other) =>
      other is ProfileMenuSpot && other._key == _key;

  @override
  int get hashCode => _key.hashCode;

  @override
  String toString() => 'ProfileMenuSpot($_key)';
}

/// How the classic profile draws an entry: a tile of the grid (a big icon with the name under it, what every feature gets
/// unless it asks otherwise) or a row of the list under it (support, settings).
enum ProfileMenuShape { grid, list }

/// A row in the profile menu (or an icon in the profile header).
class ProfileMenuEntry implements SlotEntry {
  const ProfileMenuEntry({
    required this.id,
    required this.order,
    required this.titleKey,
    required this.iconBuilder,
    required this.onTap,
    this.feature,
    this.placement = ProfileMenuPlacement.menu,
    this.shape = ProfileMenuShape.grid,
    this.visible,
    this.hasDot = false,
    this.spots = const <ProfileMenuSkin, ProfileMenuSpot>{},
    this.iconBuilders = const <ProfileMenuSkin, WidgetBuilder>{},
    this.titleKeys = const <ProfileMenuSkin, String>{},
    this.iconKey,
  });

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;
  final ProfileMenuPlacement placement;

  /// Grid tile or list row on the classic profile; the other skins draw their own way.
  final ProfileMenuShape shape;

  /// Per-skin position; a skin missing here draws the entry at
  /// [ProfileMenuSpot.standard].
  final Map<ProfileMenuSkin, ProfileMenuSpot> spots;

  ProfileMenuSpot spotIn(ProfileMenuSkin skin) =>
      spots[skin] ?? ProfileMenuSpot.standard;

  /// Per-skin icon, for a row whose picture differs between skins; a skin
  /// missing here draws [iconBuilder].
  final Map<ProfileMenuSkin, WidgetBuilder> iconBuilders;

  WidgetBuilder iconIn(ProfileMenuSkin skin) =>
      iconBuilders[skin] ?? iconBuilder;

  /// What a base list draws for the icon of [skin]: the panel's upload over [iconIn] when this entry has an [iconKey], else [iconIn].
  WidgetBuilder panelIconIn(ProfileMenuSkin skin) {
    final key = iconKey;
    final under = iconIn(skin);
    return key == null ? under : (context) => AppFeatureIcon(iconKey: key, fallback: under);
  }

  /// Per-skin title, for a row a skin names differently; a skin missing here
  /// draws [titleKey].
  final Map<ProfileMenuSkin, String> titleKeys;

  /// The key of this entry's icon in the panel's icon list (`<feature>.menu.<name>`); null for an entry whose icon is not a picture.
  /// The panel's upload wins over a skin's [iconBuilders], which wins over [iconBuilder] (see [AppFeatureIcon]).
  final String? iconKey;

  String titleIn(ProfileMenuSkin skin) => titleKeys[skin] ?? titleKey;

  /// Translation key; the base translates it.
  final String titleKey;
  final WidgetBuilder iconBuilder;
  final void Function(BuildContext context) onTap;

  /// Extra per-user condition (e.g. "a code is on for this user").
  /// Null means always shown (when the feature is open).
  final bool Function(BuildContext context)? visible;

  /// Draws the red "something new" dot on the row (something new waiting).
  final bool hasDot;
}

final SlotRegistry<ProfileMenuEntry> profileMenuEntries =
    SlotRegistry<ProfileMenuEntry>('profile.menu');

/// The open menu rows a [skin] draws at [spot], in [ProfileMenuEntry.order].
/// The per-user `visible` condition is still the skin's call (it needs a
/// context).
List<ProfileMenuEntry> profileMenuEntriesAt(
  ProfileMenuSkin skin,
  ProfileMenuSpot spot, {
  int? appBuild,
}) =>
    profileMenuEntries
        .visible(appBuild: appBuild)
        .where((e) =>
            e.placement == ProfileMenuPlacement.menu && e.spotIn(skin) == spot)
        .toList(growable: false);

/// Where a [SettingsEntry] is listed: with the main rows, or in the plain
/// block of rows under the about row.
enum SettingsGroup { main, secondary }

/// A row in the settings screen.
class SettingsEntry implements SlotEntry {
  const SettingsEntry({
    required this.id,
    required this.order,
    required this.titleKey,
    required this.onTap,
    this.feature,
    this.visible,
    this.group = SettingsGroup.main,
  });

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;
  final String titleKey;
  final void Function(BuildContext context) onTap;
  final bool Function(BuildContext context)? visible;
  final SettingsGroup group;
}

final SlotRegistry<SettingsEntry> settingsEntries =
    SlotRegistry<SettingsEntry>('settings.entry');

/// How a bind ended: [message] is what the screen shows the person.
class AccountBindResult {
  const AccountBindResult.done([this.message]) : failed = false;

  const AccountBindResult.failed(String this.message) : failed = true;

  final bool failed;
  final String? message;
}

/// What the server says about how the signed-in account signs in (`GET account/links`): the email and number masked, which
/// sign-in methods are open right now and whether the account holds each, and whether the password can be changed.
class AccountLinks {
  const AccountLinks({
    this.hints = const {},
    this.methods = const {},
    this.canChangePassword = false,
  });

  factory AccountLinks.fromJson(Map<String, dynamic> json) {
    final hints = <String, String>{};
    final methods = <String, bool>{};
    final email = json['email'];
    if (email is Map && email['bound'] == true && email['hint'] is String) hints['email'] = email['hint'] as String;
    for (final m in (json['methods'] as List? ?? const [])) {
      if (m is! Map) continue;
      final type = '${m['type']}';
      methods[type] = m['bound'] == true;
      if (m['bound'] == true && m['hint'] is String) hints[type] = m['hint'] as String;
    }
    final password = json['password'];
    return AccountLinks(
      hints: hints,
      methods: methods,
      canChangePassword: password is Map && password['can_change'] == true,
    );
  }

  /// The masked value (an email, a number) the account holds, by the name the server gives it; an account without one has no entry.
  final Map<String, String> hints;

  /// Open sign-in methods by the server's type name: true when the account already holds it. A method the server does not list is closed.
  final Map<String, bool> methods;
  final bool canChangePassword;

  String? hintOf(String name) => hints[name];

  /// The same answer with [type] now held (a link that just succeeded), until the next read of the server.
  AccountLinks withBound(String type) => AccountLinks(
        hints: hints,
        methods: {...methods, type: true},
        canChangePassword: canChangePassword,
      );

  bool isOpen(String type) => methods.containsKey(type);

  bool isBound(String type) => methods[type] == true;
}

/// One line of "your account is linked to": a translation key, the masked value and its icon.
class AccountIdentityRow {
  const AccountIdentityRow({required this.titleKey, required this.hint, required this.icon});

  final String titleKey;
  final String hint;
  final IconData icon;
}

/// Where the account settings screen learns [AccountLinks]: the feature that owns the server route registers one, with the
/// words of what it adds to the screen (the screen carries none of them).
class AccountLinksSource implements SlotEntry {
  const AccountLinksSource({
    required this.id,
    required this.order,
    required this.load,
    required this.sectionTitleKey,
    required this.linkTitleKey,
    required this.identityRows,
    this.feature,
  });

  /// Title of the "your account is linked to" section.
  final String sectionTitleKey;

  /// The "link" row and its sheet.
  final String linkTitleKey;

  /// The email and the number the account signs in with, masked, in the order they are shown.
  final List<AccountIdentityRow> Function(AccountLinks links) identityRows;

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;

  /// Null when the server cannot say (offline, error): the screen then shows a row that reads it again, and the entries
  /// answer for themselves.
  final Future<AccountLinks?> Function() load;
}

final SlotRegistry<AccountLinksSource> accountLinksSources = SlotRegistry<AccountLinksSource>('settings.account_links');

/// A way to link one more sign-in to the account (a number, a provider), or an action on the sign-ins it has (change the
/// password). The account settings screen lists the actions as rows and every link in one "Link" sheet; it knows no provider.
class AccountBindEntry implements SlotEntry {
  const AccountBindEntry({
    required this.id,
    required this.order,
    required this.titleKey,
    required this.iconAsset,
    required this.isBound,
    required this.bind,
    this.feature,
    this.isAction = false,
    this.icon,
    this.tintIcon = false,
    this.plateOnDark = false,
    this.type,
    this.availableWhen,
    this.subtitleFor,
  });

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;

  /// Translation key; the screen translates it.
  final String titleKey;
  final String iconAsset;

  /// Read each time the screen draws, so the row follows the account.
  final bool Function() isBound;

  /// Runs the link. A message comes back for the screen to show.
  final Future<AccountBindResult> Function(BuildContext context) bind;

  /// A row that opens a flow each time (change the password) rather than links a sign-in: a chevron on its right
  /// instead of the link sheet, and a tap runs [bind] even when [isBound] says true.
  final bool isAction;

  /// A Material icon for the row, for a provider with no logo file.
  final IconData? icon;

  /// true: [iconAsset] is a one-colour glyph that the screen colours with the icon colour so it shows in light and
  /// dark; false: it is a coloured brand mark drawn as it is.
  final bool tintIcon;

  /// true: [iconAsset] is a coloured mark drawn for a light ground; on the dark look it sits on a disc of the light
  /// look's card colour so it keeps its own colours.
  final bool plateOnDark;

  /// The name the server knows this sign-in by. With the server's answer in hand the entry shows only when the server
  /// lists it as open, and "bound" follows the server.
  final String? type;

  /// Whether the entry shows, given what the server said (null while it has not answered). Default: always.
  final bool Function(AccountLinks? links)? availableWhen;

  /// A line under the entry's title that depends on the account (a number's state), already translated; null for none.
  final String? Function(AccountLinks? links)? subtitleFor;
}

final SlotRegistry<AccountBindEntry> accountBindEntries =
    SlotRegistry<AccountBindEntry>('settings.account_bind');

enum UserProfilePlacement { tab, section, honor }

/// Whose profile is on screen: enough for a block to draw itself without
/// asking the profile feature again. Only [id] is certain; [name] and [image]
/// are what the screen already holds, and [data] is the raw user payload.
class UserProfileSubject {
  const UserProfileSubject({
    required this.id,
    this.name,
    this.image,
    this.data = const {},
  });

  final String id;
  final String? name;
  final String? image;
  final Map<String, dynamic> data;
}

Widget _noBlock(BuildContext context, String userId) =>
    const SizedBox.shrink();

/// A block on someone's profile page (counts row, a tab, a shelf…).
/// Give [builder] (just the user id, as every section did) or [subjectBuilder]
/// (the whole [UserProfileSubject]); a page draws it through [build], which
/// prefers the richer one.
class UserProfileSection implements SlotEntry {
  const UserProfileSection({
    required this.id,
    required this.order,
    this.builder = _noBlock,
    this.subjectBuilder,
    this.titleKey,
    this.feature,
    this.placement = UserProfilePlacement.section,
  });

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;
  final UserProfilePlacement placement;

  /// Translation key of the tab's title when [placement] is a tab; the skin
  /// translates it, so it needs no table of feature names.
  final String? titleKey;

  /// [userId] is the profile being viewed (not necessarily the signed-in user).
  final Widget Function(BuildContext context, String userId) builder;

  /// The same with the viewed user's name, image and payload.
  final Widget Function(BuildContext context, UserProfileSubject subject)?
      subjectBuilder;

  Widget build(BuildContext context, UserProfileSubject subject) =>
      subjectBuilder != null
          ? subjectBuilder!(context, subject)
          : builder(context, subject.id);
}

final SlotRegistry<UserProfileSection> userProfileSections =
    SlotRegistry<UserProfileSection>('profile.section');

// ─────────────────────── Launch / banners ───────────────────────

/// A full screen the app may open on instead of the layout once the user is signed in (the opening
/// banner). The splash asks every visible entry to [prepare] (a short, capped wait), then goes to the
/// [route] of the first one whose [hasContent] is true; none ⇒ the layout.
class OpeningScreen implements SlotEntry {
  const OpeningScreen({
    required this.id,
    required this.order,
    required this.route,
    required this.prepare,
    required this.hasContent,
    this.feature,
  });

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;
  final String route;

  /// Starts and waits for the data. The splash caps the wait; a slow or failed answer is "no content".
  final Future<void> Function() prepare;
  final bool Function() hasContent;

  /// Two entries are the same screen when they name the same place; the
  /// closures are rebuilt on every module registration (logout, tests) and
  /// must not make the second registration look like a different feature.
  @override
  bool operator ==(Object other) =>
      other is OpeningScreen &&
      other.id == id &&
      other.order == order &&
      other.feature == feature &&
      other.route == route;

  @override
  int get hashCode => Object.hash(id, order, feature, route);
}

final SlotRegistry<OpeningScreen> openingScreens =
    SlotRegistry<OpeningScreen>('launch.opening_screen');

/// A screen a signed-out user sees once, on the first runs, before the welcome page (an intro). The
/// splash and the language screen go to the [route] of the first visible step that is not [isDone];
/// when every step is done, or none is registered, they go to the welcome page.
class FirstRunStep implements SlotEntry {
  const FirstRunStep({
    required this.id,
    required this.order,
    required this.route,
    required this.isDone,
    this.feature,
  });

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;
  final String route;
  final bool Function() isDone;

  @override
  bool operator ==(Object other) =>
      other is FirstRunStep &&
      other.id == id &&
      other.order == order &&
      other.feature == feature &&
      other.route == route;

  @override
  int get hashCode => Object.hash(id, order, feature, route);
}

final SlotRegistry<FirstRunStep> firstRunSteps =
    SlotRegistry<FirstRunStep>('launch.first_run');

/// The route of the first first-run step still to show, or null when there is none.
String? pendingFirstRunRoute() {
  for (final step in firstRunSteps.visible()) {
    if (!step.isDone()) return step.route;
  }
  return null;
}

/// One thing the app-wide strip shows: a free [kind] (the renderer that draws
/// it is registered under that name) and the free [payload] it carries. The
/// strip queue orders by [priority], shows each for [duration] and drops a
/// second item with the same [id].
class StripItem {
  const StripItem({
    required this.id,
    required this.kind,
    this.payload,
    this.priority = 0,
    this.duration = const Duration(seconds: 5),
  });

  final String id;
  final String kind;
  final dynamic payload;
  final int priority;
  final Duration duration;
}

/// One banner place of the app-wide strip, drawn by the host above every
/// screen for as long as it is registered and visible. [builder] gets the
/// strip queue's current item when that item is of this renderer's kind
/// ([id]), null otherwise: a renderer that draws from its own data ignores it.
class StripRenderer implements SlotEntry {
  const StripRenderer({
    required this.id,
    required this.builder,
    this.order = 0,
    this.feature,
    this.gated = true,
  });

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;

  /// [dismiss] ends the current queue item before its time.
  final Widget Function(BuildContext context, StripItem? item, VoidCallback dismiss)
      builder;

  /// True: hidden where a [StripGate] or the host's own rules keep strips away.
  /// False: always drawn.
  final bool gated;
}

final SlotRegistry<StripRenderer> stripRenderers =
    SlotRegistry<StripRenderer>('shell.strip');

/// A screen that keeps gated strips away: [blocks] gets the visible route name.
class StripGate implements SlotEntry {
  const StripGate({
    required this.id,
    required this.blocks,
    this.order = 0,
    this.feature,
  });

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;
  final bool Function(String? route) blocks;
}

final SlotRegistry<StripGate> stripGates =
    SlotRegistry<StripGate>('shell.strip_gate');

// ─────────────────────── Share destinations ───────────────────────

/// What a share screen hands to a destination: the wire message, the cover it
/// shows, and what to run once the destination really sent it.
class ShareContent {
  const ShareContent({required this.message, this.mediaUrl, this.onSent});

  final String message;
  final String? mediaUrl;
  final VoidCallback? onSent;
}

/// One place a share can go besides the system share sheet ("a contacts list"…). The
/// share screen of any shareable item draws `shareDestinations.visible()` and
/// names none of them; the feature that owns a destination puts it here.
class ShareDestination implements SlotEntry {
  const ShareDestination({
    required this.id,
    required this.titleKey,
    required this.icon,
    required this.open,
    this.feature,
    this.order = 0,
  });

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;

  /// Translation key of the row's title.
  final String titleKey;
  final IconData icon;

  /// Opens the destination's own picker. Calls [ShareContent.onSent] when the
  /// share went through.
  final Future<void> Function(BuildContext context, ShareContent content) open;
}

final SlotRegistry<ShareDestination> shareDestinations =
    SlotRegistry<ShareDestination>('share.destination');

// ─────────────────────── Notifications ───────────────────────

/// Where a tapped push goes. The base owns the push plumbing; each feature
/// registers the `type` values it sends and what opening one does.
class NotificationRoute implements SlotEntry {
  const NotificationRoute({
    required this.id,
    required this.open,
    this.feature,
    this.order = 0,
    this.alreadyOnScreen,
  });

  /// The server's notification `type` this handles. Unique.
  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;

  /// [data] is the push payload.
  final void Function(NavigatorState navigator, Map<String, dynamic> data)
      open;

  /// True when the screen this push is about is already open, so the push is
  /// not shown on top of it. Null: always shown.
  final bool Function(Map<String, dynamic> data)? alreadyOnScreen;
}

final SlotRegistry<NotificationRoute> notificationRoutes =
    SlotRegistry<NotificationRoute>('notification.route');

/// The route for [type], or null when no installed (and open) feature handles
/// it — the caller then falls back to the home screen instead of crashing.
NotificationRoute? notificationRouteFor(String? type, {int? appBuild}) {
  if (type == null) return null;
  for (final route in notificationRoutes.visible(appBuild: appBuild)) {
    if (route.id == type) return route;
  }
  return null;
}

/// What a feature teaches the push handling about its own payloads: the `type` of a push that names none ([typeOf], by the keys it
/// carries). The base reads no
/// payload key of any feature.
class PushPayloadReader implements SlotEntry {
  const PushPayloadReader({
    required this.id,
    this.feature,
    this.order = 0,
    this.typeOf,
  });

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;

  /// The type of a push that carries none, or null when this payload is not its own.
  final String? Function(Map<String, dynamic> raw)? typeOf;
}

final SlotRegistry<PushPayloadReader> pushPayloadReaders =
    SlotRegistry<PushPayloadReader>('notification.payload');

// ───────────────────────── Sign-in ─────────────────────────

/// One way to sign in that is not the base's own email form: each login extension
/// registers one. The intro and login screens
/// draw `loginMethods.visible()` in their own skin (a wide button, a round icon)
/// and know none of the methods; the entry only carries what to draw and what
/// tapping does.
class LoginMethodEntry implements SlotEntry {
  const LoginMethodEntry({
    required this.id,
    required this.order,
    required this.iconAsset,
    required this.titleKey,
    required this.onTap,
    required this.feature,
    this.oneTap = true,
    this.available,
    this.loading,
    this.tintIcon = false,
    this.iconSize,
    this.profilePrefill,
  });

  /// The `type` the server's login route knows it by: the method's wire name.
  @override
  final String id;
  @override
  final int order;

  /// The extension's slug (its feature slug): the server closing it hides the entry.
  @override
  final String? feature;

  final String iconAsset;

  /// true: [iconAsset] is a one-colour glyph that the screen colours with its text colour so it shows in light and
  /// dark; false: it is a coloured brand mark drawn as it is.
  final bool tintIcon;

  /// The icon's side on the intro screen; null draws the skin's default size.
  final double? iconSize;

  /// What the provider already knows about the person (a name, a photo link), read out of the answer its sign-in
  /// returned; the "add your information" screen starts from it. Null: nothing to start from.
  final ProfilePrefill? Function(Object? answer)? profilePrefill;

  /// A translation key, drawn with `.tr()` by the skin.
  final String titleKey;

  /// true: the tap signs in and fits a compact row of round icons.
  /// false: the tap opens the method's own screen and is drawn as a full button only.
  final bool oneTap;

  /// Whether this device can use it (a platform-only method). Null = always.
  final bool Function()? available;

  /// True while the sign-in is in flight, so the skin can draw its spinner. Null = never.
  final ValueListenable<bool>? loading;

  final void Function(BuildContext context) onTap;

  bool get usableHere => available?.call() ?? true;
}

/// What a provider already knows about the person, to fill the "add your information" screen.
class ProfilePrefill {
  const ProfilePrefill({this.name, this.photoUrl});

  final String? name;
  final String? photoUrl;
}

final SlotRegistry<LoginMethodEntry> loginMethods =
    SlotRegistry<LoginMethodEntry>('auth.login_method');

/// The entries a screen should draw now: open on the server, usable on this device,
/// and [compactOnly] keeps just the one-tap ones (the round-icon row).
List<LoginMethodEntry> visibleLoginMethods({int? appBuild, bool compactOnly = false}) =>
    loginMethods
        .visible(appBuild: appBuild)
        .where((e) => e.usableHere && (!compactOnly || e.oneTap))
        .toList(growable: false);

// ───────────────────────── Home tabs ─────────────────────────

/// One tab of the home strip. The base never names a tab: each feature that owns a
/// home surface registers one (a list, a feed...)
/// and a feature that is not installed, or that the server closed, leaves no tab.
/// With none registered the home is just the search entry and an empty state.
///
/// A skin draws the strip from the visible entries and gives each id its own body;
/// an id it has no body for is skipped.
/// A card as a skin draws it: the item the tab's feature lists, its place in the list (0-based) and what tapping it does.
typedef HomeCardBuilder = Widget Function(Object item, int index, VoidCallback onTap);

/// What a skin hands the body of a home tab: the side padding of its grid, its own card, and what it shows when the list is
/// empty. The tab's feature supplies the data and the tapping; the skin supplies the look.
class HomeTabBodyArgs {
  const HomeTabBodyArgs({
    required this.horizontalPadding,
    this.buildCard,
    this.emptyState,
    this.goToTab,
  });

  /// Asks the home to show another of its tabs, by id.
  final void Function(String tabId)? goToTab;

  final double horizontalPadding;
  /// How a list item is drawn as a card; null = no card (the live tab then draws nothing), so a look that shows a list gives one: the base look's is `baseHomeTabArgs()`.
  final HomeCardBuilder? buildCard;
  /// Null = the tab's own empty state.
  final WidgetBuilder? emptyState;
}

/// One page of the home strip that a tab entry offers next to its siblings (a tab can offer two or more).
class HomeSubTab {
  const HomeSubTab({required this.id, required this.titleKey, required this.body, this.isDefault = false});

  final String id;
  final String titleKey;
  final Widget Function(BuildContext context, HomeTabBodyArgs args) body;

  /// The strip opens on this page (unless the panel names another tab as the home screen).
  final bool isDefault;
}

/// One drawn tab of the home strip: what the page needs to label it and to fill it.
class HomeTabView {
  const HomeTabView({required this.id, required this.titleKey, required this.body, this.tagKey, this.isDefault = false});

  final String id;
  final String titleKey;
  final String? tagKey;
  final Widget Function(BuildContext context, HomeTabBodyArgs args) body;
  final bool isDefault;
}

class HomeTabEntry implements SlotEntry {
  const HomeTabEntry({
    required this.id,
    required this.order,
    required this.feature,
    this.available,
    this.titleKey,
    this.stickyTitleKey,
    this.body,
    this.onSelected,
    this.onEndReached,
    this.tagKey,
    this.subTabs = const <HomeSubTab>[],
    this.onHomeShown,
    this.onHomeLeft,
  });

  /// A small tag drawn on the tab's label (a translation key), or null.
  final String? tagKey;

  /// A tab that is several pages of the strip: each is drawn as a tab of its own, in this order.
  final List<HomeSubTab> subTabs;

  /// Runs when the home page opens / closes: start and drop what the tab's lists keep running.
  final void Function()? onHomeShown;
  final void Function()? onHomeLeft;

  /// The tab's id.
  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;

  /// A panel switch that can still hide the tab inside an open feature
  /// (a server setting). Null = always.
  final bool Function()? available;

  /// Translation key of the tab's label.
  final String? titleKey;

  /// The label on the sticky-tabs strip, when it differs from [titleKey].
  final String? stickyTitleKey;

  /// The tab's body, drawn by whichever skin carries the tab. Null for a tab the home draws itself.
  final Widget Function(BuildContext context, HomeTabBodyArgs args)? body;

  /// Runs when the user lands on the tab (again): refresh its data.
  final void Function()? onSelected;

  /// Runs when the user scrolls the home to the end of the tab: load its next page.
  final void Function()? onEndReached;

  bool get usableNow => available?.call() ?? true;
}

final SlotRegistry<HomeTabEntry> homeTabs = SlotRegistry<HomeTabEntry>('home.tab');

/// The tabs the strip draws now, in order: every open tab entry, a tab with sub-tabs as one tab per sub-tab.
List<HomeTabView> homeTabViews({int? appBuild}) {
  final out = <HomeTabView>[];
  for (final e in homeTabs.visible(appBuild: appBuild)) {
    if (!e.usableNow) continue;
    if (e.feature != null && !AppFeatures.isInstalledAndOpen(e.feature!, appBuild: appBuild)) continue;
    if (e.subTabs.isNotEmpty) {
      for (final s in e.subTabs) {
        out.add(HomeTabView(id: s.id, titleKey: s.titleKey, body: s.body, isDefault: s.isDefault));
      }
    } else if (e.body != null) {
      out.add(HomeTabView(id: e.id, titleKey: e.titleKey ?? '', tagKey: e.tagKey, body: e.body!));
    }
  }
  return out;
}

/// The body of the home tab [id] for a skin, or null when no module registered a body for it.
Widget? homeTabBody(String id, BuildContext context, HomeTabBodyArgs args) {
  for (final e in homeTabs.visible()) {
    if (e.id == id && e.body != null) return e.body!(context, args);
  }
  return null;
}

/// Tells the tab [id] the user landed on it.
void homeTabSelected(String id) {
  for (final e in homeTabs.visible()) {
    if (e.id == id) e.onSelected?.call();
  }
}

/// Tells the tab [id] the user reached the end of it.
void homeTabEndReached(String id) {
  for (final e in homeTabs.visible()) {
    if (e.id == id) e.onEndReached?.call();
  }
}

/// The label of the home tab [id]; empty when the tab has none. [sticky] asks for the sticky-tabs strip's own wording.
String homeTabTitleKey(String id, {bool sticky = false}) {
  for (final e in homeTabs.visible()) {
    if (e.id != id) continue;
    return (sticky ? e.stickyTitleKey : null) ?? e.titleKey ?? '';
  }
  return '';
}

/// The tabs of the home strip besides the ones the page draws itself ([own], by id): open now, with a body, in the strip's order. A page that
/// lays out some tabs of its own (its own lists, Discover) calls this for the rest and gives each its place, so it never names a tab it does not own.
List<HomeTabEntry> homeTabsBesides(Set<String> own, {int? appBuild}) => [
      for (final e in homeTabs.visible(appBuild: appBuild))
        if (!own.contains(e.id) &&
            e.body != null &&
            e.usableNow &&
            (e.feature == null || AppFeatures.isInstalledAndOpen(e.feature!, appBuild: appBuild)))
          e,
    ];

/// Whether the home strip carries the tab [id] right now: the module is in this build
/// (it registered the entry), the panel switch is on, and the server says the feature is
/// installed and open. A server that sends no row for the feature leaves the tab closed
/// (not open, as the other slots do), so an empty base shows no tab.
bool homeTabShown(String id, {int? appBuild}) => homeTabs
    .visible(appBuild: appBuild)
    .any((e) =>
        e.id == id &&
        e.usableNow &&
        (e.feature == null ||
            AppFeatures.isInstalledAndOpen(e.feature!, appBuild: appBuild)));
