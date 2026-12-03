import 'package:general/src/core/base/nav_tab.dart';
import 'package:general/src/core/index.dart';

/// A [NavTab]'s icon as every bar draws it: the tab's own icon for [active],
/// with its unread [NavTab.unread] over it when that is above zero.
class NavTabIcon extends StatelessWidget {
  const NavTabIcon({super.key, required this.tab, required this.active});

  final NavTab tab;
  final bool active;

  @override
  Widget build(BuildContext context) {
    final icon = tab.iconBuilder(context, active: active);
    final unread = tab.unread;
    if (unread == null) return icon;
    return ValueListenableBuilder<int>(
      valueListenable: unread,
      child: icon,
      builder: (context, count, icon) => count > 0
          ? Badge(label: Text(count > 99 ? '99+' : '$count'), child: icon)
          : icon!,
    );
  }
}
