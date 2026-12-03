import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/ui/color_manager.dart';

/// Draws the home actions features registered for [placement], side by side,
/// in their order. A base with no such feature draws nothing — which is how a
/// removed feature's button disappears without the header knowing its name.
class HomeActionsRow extends StatelessWidget {
  const HomeActionsRow({
    super.key,
    this.color,
    this.size = 24,
    this.placement = HomeActionPlacement.header,
    this.padding = EdgeInsets.zero,
    this.glyphs = const {},
    this.exclude = const {},
    this.skin,
    this.cell,
    this.order = const {},
  });

  final Color? color;
  final double size;
  final HomeActionPlacement placement;

  /// Drawn around the actions only when there are some, so an empty place
  /// leaves no gap on the screen.
  final EdgeInsetsGeometry padding;

  /// Icons this header draws differently from the action's own, by action id.
  final Map<String, HomeGlyphBuilder> glyphs;

  /// Action ids this header does not show (the default header has never had
  /// that action; its content is the cards on the tab body).
  final Set<String> exclude;

  /// Which header this row sits in; actions hidden there are left out.
  final String? skin;

  /// Wraps every action in the same cell (a fixed box, so the gaps between icons are equal). Null draws the actions as they are.
  final Widget Function(Widget action)? cell;

  /// Where this header puts an action, by action id, in place of the order its feature registered it with (a skin that draws the icons in the order of its
  /// design). An action it does not name keeps its own; with none named the row is in the order the features gave, which is every header but one.
  final Map<String, int> order;

  @override
  Widget build(BuildContext context) {
    final actions = homeActions
        .visible()
        .where((a) => a.placement == placement && !exclude.contains(a.id) && !a.hiddenIn.contains(skin))
        .toList();
    if (order.isNotEmpty) {
      actions.sort((a, b) => (order[a.id] ?? a.order).compareTo(order[b.id] ?? b.order));
    }
    if (actions.isEmpty) return const SizedBox.shrink();
    Widget one(HomeAction action) {
      if (cell == null) return Builder(key: ValueKey(action.id), builder: action.builder);
      return KeyedSubtree(key: ValueKey(action.id), child: cell!(Builder(builder: action.builder)));
    }

    return HomeActionStyle(
      color: color ?? ColorManager.iconColor,
      size: size,
      glyphs: glyphs,
      skin: skin,
      child: Padding(
        padding: padding,
        child: placement == HomeActionPlacement.tabBody ||
                placement == HomeActionPlacement.body
            ? Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  for (final action in actions)
                    one(action),
                ],
              )
            : Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  for (final action in actions)
                    one(action),
                ],
              ),
      ),
    );
  }
}
