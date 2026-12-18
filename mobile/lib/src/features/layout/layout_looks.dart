import 'package:flutter/widgets.dart';

import 'package:general/src/core/base/look.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/nav_tab.dart';
import 'package:general/src/features/layout/view/nav_tab_shell.dart';
import 'package:general/src/core/ui/app_tokens.dart';
import 'package:general/src/features/layout/view/bars/classic_nav_bar.dart';
import 'package:general/src/features/layout/view/bars/compact_nav_bar.dart';
import 'package:general/src/features/layout/view/bars/floating_nav_bar.dart';
import 'package:general/src/features/layout/view/bars/mico_nav_bar.dart';
import 'package:general/src/core/base/nav_tab_art.dart';
import 'package:general/src/core/base/theme_palette.dart';
import 'package:general/src/features/layout/view/bars/palette_nav_bar.dart';

/// The bottom bar: one point, the ways the app can draw it. The ids are the ones `layout.bottom_bar` declares on the server.
const String layoutBarPoint = 'layout.bottom_bar';

/// How the page over the bar behaves (one page at a time, or every visited tab kept alive).
const String layoutShellPoint = 'layout.shell';

/// `classic` is the default and registers nothing: no choice, or one nobody brought ([navBarLookOf]), draws it.
const String barClassic = 'classic';
const String barIconsOnly = 'icons_only';
const String barCompact = 'compact';
const String barFloating = 'floating';
const String barMico = 'mico';
const String barNuo = 'nuo';
const String barSnapy = 'snapy';
const String shellKeepAlive = 'keep_alive';
const String shellAudioSocial = 'audio_social';

/// Draws the bar for the tabs the shell gives it: [currentId] lit, [onTap] for a tap on one of them.
typedef NavBarBuilder = Widget Function(List<NavTab> tabs, String currentId, ValueChanged<NavTab> onTap);

/// What a bottom-bar look is: its [build], and the colour the page behind it takes when the bar floats over it.
@immutable
class NavBarLook {
  const NavBarLook({required this.build, this.scaffoldBackground, this.hidesNewChatButton = false});

  final NavBarBuilder build;

  /// Read on every build (the panel repaints colours); null leaves the page to the theme.
  final Color Function()? scaffoldBackground;

  /// The look has no floating new-chat button over its chats list (a chat is started from the list's menu or a profile).
  final bool hidesNewChatButton;
}

/// What a shell look changes about the pages over the bar.
@immutable
class LayoutShellLook {
  const LayoutShellLook({this.keepAlive = false, this.hiddenTabs = const {}, this.extraTabs = const [], this.tabIcons = const {}, this.tabLabels = const {}, this.hidesNewChatButton = false});

  /// Every tab the user has opened stays mounted (the pages keep their state); false rebuilds the page on every switch.
  final bool keepAlive;

  /// Tabs this look leaves out of its bar, by id (a tab whose feature the look reaches another way).
  final Set<String> hiddenTabs;

  /// Tabs this look adds to its bar, by their own [NavTab.order] (a tab made of the pages of tabs it hides).
  final List<NavTab> extraTabs;

  /// The look's own icon for a tab, by tab id (drawn instead of what the panel uploaded for it).
  final Map<String, NavTabIconOverride> tabIcons;

  /// The look's own name for a tab, by tab id: a translation key, drawn instead of the tab's own (a tab can be shown under another name).
  final Map<String, String> tabLabels;

  /// The look has no floating new-chat button over the chats list (see [NavBarLook.hidesNewChatButton]).
  final bool hidesNewChatButton;
}

/// Puts the layout's looks into the base's look registry. Idempotent: a logout re-registers the modules.
void registerLayoutLooks() {
  lookRegistry
    ..register(LookRegistration<NavBarLook>(
      point: layoutBarPoint,
      look: barIconsOnly,
      value: NavBarLook(
        build: (tabs, currentId, onTap) => ClassicNavBar(
          tabs: tabs,
          index: tabs.indexWhere((t) => t.id == currentId),
          onTap: onTap,
          showLabels: false,
        ),
      ),
    ))
    ..register(LookRegistration<NavBarLook>(
      point: layoutBarPoint,
      look: barCompact,
      value: NavBarLook(
        build: (tabs, currentId, onTap) => CompactNavBar(tabs: tabs, currentId: currentId, onTap: onTap),
      ),
    ))
    ..register(LookRegistration<NavBarLook>(
      point: layoutBarPoint,
      look: barMico,
      value: NavBarLook(
        build: (tabs, currentId, onTap) => MicoNavBar(tabs: tabs, currentId: currentId, onTap: onTap),
        hidesNewChatButton: true,
      ),
    ))
    // the gift themes Nuo and Snapy: one bar in the fixed colours of the theme chosen (their palettes differ, the shape is the same: DESIGN.md 1.3)
    ..register(LookRegistration<NavBarLook>(
      point: layoutBarPoint,
      look: barNuo,
      value: NavBarLook(build: (tabs, currentId, onTap) => PaletteNavBar(tabs: tabs, currentId: currentId, onTap: onTap, art: NavTabArts.of(barNuo))),
    ))
    ..register(LookRegistration<NavBarLook>(
      point: layoutBarPoint,
      look: barSnapy,
      value: NavBarLook(build: (tabs, currentId, onTap) => PaletteNavBar(tabs: tabs, currentId: currentId, onTap: onTap, art: NavTabArts.of(barSnapy))),
    ))
    ..register(LookRegistration<NavBarLook>(
      point: layoutBarPoint,
      look: barFloating,
      value: NavBarLook(
        build: (tabs, currentId, onTap) => FloatingNavBar(tabs: tabs, currentId: currentId, onTap: onTap),
        scaffoldBackground: () => AppRole.background,
      ),
    ));
}

/// The bar chosen now, or null for the classic one: asked where the bar is drawn, so a theme that registers after the layout counts, and a closed gate answers null.
NavBarLook? chosenNavBar() => navBarLookOf(Look.idOf(layoutBarPoint));

/// The bar a value of `layout.bottom_bar` draws, or null for the classic one. A bar the layout draws itself is in the registry and comes first. Any other value is the bar of a
/// theme: one bar in the fixed colours of the theme chosen, with the pictures the theme brought under that value. A value no installed feature brought pictures or a palette for is
/// the classic bar.
NavBarLook? navBarLookOf(String? id) {
  if (id == null || id == barClassic) return null;
  for (final e in lookRegistry.all) {
    if (e.point == layoutBarPoint && e.look == id && e.value is NavBarLook) return e.value as NavBarLook;
  }
  final art = NavTabArts.of(id);
  final brought = art.isNotEmpty || lookRegistry.all.any((e) => e.point == themesPalettePoint && e.look == id && e.value is ThemePalette);
  if (!brought) return null;
  return NavBarLook(build: (tabs, currentId, onTap) => PaletteNavBar(tabs: tabs, currentId: currentId, onTap: onTap, art: art));
}

/// What the chosen shell and bar looks tell the other features about the chrome around them (read by the chats list: no floating new-chat button).
const String layoutChromePlace = 'layout.chrome';

/// Fills [layoutChromePlace]; idempotent (a logout re-registers the modules).
void registerLayoutChromePlace() {
  Places.register(
    layoutChromePlace,
    PlaceEntry(
      id: 'layout',
      data: {
        'hidesNewChatButton': () => (Look.of<LayoutShellLook>(layoutShellPoint)?.hidesNewChatButton ?? false) || (chosenNavBar()?.hidesNewChatButton ?? false),
      },
    ),
  );
}
