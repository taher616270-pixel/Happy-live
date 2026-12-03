import 'package:general/src/core/base/nav_tab.dart';
import 'package:general/src/core/index.dart';

/// Which bottom-nav tab is on screen, whichever shell is running: both shells
/// publish the current tab's id through [LayoutBloc].
abstract final class ActiveShellTab {
  static bool isProfile(String? tabId) => tabId == profileNavTabId;

  static bool get profileVisible => isProfile(di<LayoutBloc>().state.tabId);
}
