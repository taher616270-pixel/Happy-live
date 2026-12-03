import 'package:general/src/core/base/menu_refresh.dart';
import 'package:general/src/core/base/nav_tab.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/layout/layout_assets.dart';
import 'package:general/src/features/layout/notifications/system_messages_source.dart';
import 'package:general/src/features/ui_theme/theme_screens.dart';

/// The one tab of the base: last in every bar (order 100), after the tabs the
/// features register. A look that replaces the shell draws its own profile
/// page in its place.
final NavTab profileNavTab = NavTab(
  id: profileNavTabId,
  order: 100,
  labelKey: StringManager.mine,
  pageBuilder: (_) => buildProfileScreen(),
  iconBuilder: (_, {required active}) => NavBarIcon(
    tabIndex: 4,
    iconKey: 'base.nav.slot_5',
    isSelected: active,
    fixedImageAsset: LayoutAssets.profile,
    size: 28.5.h,
  ),
  onEntered: enterProfileTab,
  unread: SystemMessagesUnread.shared,
);

/// What the profile page shows on entry: the data a feature keeps there.
void enterProfileTab() {
  refreshMenu(args: const {'onlyIfUnknown': true}, includeUser: false);
}
