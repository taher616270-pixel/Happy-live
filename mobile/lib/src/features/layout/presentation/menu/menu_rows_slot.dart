import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/layout/presentation/menu/list_tile_body.dart';

/// Draws the menu-row registry at [spot] as list rows: what any feature registered with `profileMenuEntries`. With [shape] it draws only
/// the entries of that shape (the profile's list card asks for `list`; its tiles are `MenuGridCard`'s).
/// Every page that replaces the menu page draws it (see `menu_places.dart`).
class MenuRowsSlot extends StatelessWidget {
  const MenuRowsSlot({
    super.key,
    this.spot = ProfileMenuSpot.standard,
    this.gapAfterEach = true,
    this.divided = false,
    this.shape,
  });

  final ProfileMenuSpot spot;
  final bool gapAfterEach;

  /// A hairline under each row (the list card), instead of the gap.
  final bool divided;
  final ProfileMenuShape? shape;

  @override
  Widget build(BuildContext context) {
    const skin = ProfileMenuSkin('classic');
    return Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        for (final entry in profileMenuEntriesAt(skin, spot))
          if ((shape == null || entry.shape == shape) && entry.visible?.call(context) != false) ...[
            ListTileBody(
              iconBuilder: entry.panelIconIn(skin),
              title: entry.titleIn(skin).tr(),
              onTap: () => entry.onTap(context),
            ),
            if (divided) AppDivider(indent: AppSpace.lg.w) else if (gapAfterEach) AppSpace.xs.hBox,
          ],
      ],
    );
  }
}
