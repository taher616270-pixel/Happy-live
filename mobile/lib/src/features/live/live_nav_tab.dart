import 'package:general/src/core/base/nav_tab.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/widgets/nav_bar_icon.dart';
import 'package:general/src/features/live/live_assets.dart';
import 'package:general/src/features/live/live_config.dart';
import 'package:general/src/features/live/live_strings.dart';
import 'package:general/src/features/live/presentation/home/live_page.dart';

/// The id of the broadcast's tab of the bottom bar: while the bar has it the home's strip has no Live tab (it would be the same page twice).
const String liveBarTabId = 'live';

/// The panel's key of the tab's icons, without the state: `live.nav.live.active` / `.inactive`. While none is uploaded the bundled camera is drawn.
const String liveNavIconKey = 'live.nav.live';

/// The broadcast's tab of the bottom bar, in every look: its own icon, and its own page with the Follow, Trend and Global tabs ([LivePage]). Present while the
/// broadcast is on.
final NavTab liveNavTab = NavTab(
  id: liveBarTabId,
  order: 2,
  feature: 'live',
  labelKey: LiveStrings.live,
  isAvailable: () => liveEnabled.value,
  pageBuilder: (_) => const LivePage(),
  iconBuilder: (_, {required active}) => NavBarIcon(
    tabIndex: 5,
    iconKey: liveNavIconKey,
    isSelected: active,
    fixedImageAsset: LiveAssets.startLiveBroadcast,
    size: 28.5.h,
  ),
);
