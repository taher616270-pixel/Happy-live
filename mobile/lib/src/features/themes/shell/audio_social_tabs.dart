import 'package:general/src/core/base/nav_tab.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/layout/view/nav_tab_shell.dart';

/// The translation key of the voice rooms' tab: the party ("حفلة") in every look (owner, 2026-11-27).
const String partyTabKey = 'Party';

/// The place the voice rooms fill with their list page (`room.audio_page`): the theme names the place, never the rooms.
const String audioPagePlace = 'room.audio_page';

/// The Audio tab: the voice rooms as a list. Present while the voice rooms are (its own switch, `voice_rooms`). The chat, moments and reels
/// keep their own icons in the bar: the look adds this one tab and hides only games.
final NavTab audioNavTab = NavTab(
  id: 'audio',
  order: 3,
  feature: 'voice_rooms',
  labelKey: partyTabKey,
  pageBuilder: (_) => const PlaceView(audioPagePlace),
  iconBuilder: (_, {required active}) => NavBarIcon(tabIndex: 1, isSelected: active, fallbackIcon: Icons.graphic_eq_rounded, size: 28.5.h),
);

const String _navDir = 'lib/src/features/themes/assets/nav';

/// The picture of each tab of the bar in this look: a thin line icon, one colour with the active one filled (the details are holes in it), so the
/// bar's own colours tint it and it reads on a light bar and on a dark one. It is drawn instead of what the panel uploaded for these tabs.
/// The lit one has a soft accent halo under it. The reels tab keeps its own "+" while it is the current tab (a tap on it opens the upload).
final Map<String, NavTabIconOverride> audioSocialTabIcons = {
  'home': _svg('home'),
  'audio': _svg('audio'),
  'chat': _svg('chat'),
  'moment': _svg('moments'),
  'reels': _svg('reels', whenActive: false),
  'profile': _svg('me'),
};

NavTabIconOverride _svg(String name, {bool whenActive = true}) => (context, {required bool active}) {
      if (active && !whenActive) return null;
      final style = NavBarIconStyle.maybeOf(context);
      final tint = active ? (style?.activeColor ?? ColorManager.bottomNavActiveColor) : (style?.inactiveColor ?? ColorManager.bottomNavInactiveColor);
      final size = style?.size ?? 28.5.h;
      final icon = SvgPicture.asset(
        '$_navDir/nav_${name}_${active ? 'active' : 'inactive'}.svg',
        width: size,
        height: size,
        colorFilter: ColorFilter.mode(tint, BlendMode.srcIn),
      );
      if (!active) return icon;
      return Stack(
        alignment: Alignment.center,
        clipBehavior: Clip.none,
        children: [
          // the soft accent halo under the lit icon (the real bar lights its current tab with a violet glow)
          Container(
            key: const ValueKey('nav_halo'),
            width: size * 1.5,
            height: size * 1.5,
            decoration: BoxDecoration(
              shape: BoxShape.circle,
              gradient: RadialGradient(colors: [AppRole.accent.withValues(alpha: 0.32), AppRole.accent.withValues(alpha: 0)]),
            ),
          ),
          icon,
        ],
      );
    };
