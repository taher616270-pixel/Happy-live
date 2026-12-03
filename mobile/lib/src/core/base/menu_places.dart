import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/profile_header_action.dart';

/// The fixed places of the menu page (القائمة, the "me" tab). The base draws a plain default page with them; a feature that
/// wants its own page registers an entry in [menuPagePlace] and the base page is not drawn at all.
///
/// The guarantee: **any page that fills [menuPagePlace] must draw [MenuHeaderSlot], [MenuRowsSlot] and
/// [MenuActionsSlot]** (wherever it likes in its layout). A feature puts a row, a header piece or a button
/// there through the registries that already exist (one way to register, no second one), and it shows in
/// the default page and in the replacing page alike, without learning which of them is drawn:
///  * rows     [MenuRowsSlot] draws the menu-row registry (`profileMenuEntries`, `slots.dart`);
///  * buttons  [MenuActionsSlot] draws the header-action registry (`profileHeaderActions`);
///  * header   [menuHeaderPlace] below, a place whose entries keep a [PlaceWidgetBuilder] under `builder`.
const String menuPagePlace = 'menu.page';

/// Under the name and picture (a badge line, a level bar). Entries are stacked, in `order`.
const String menuHeaderPlace = 'menu.header';

/// The place whose entry changes the signed-in user's name or photo: whoever owns it registers one entry
/// with a `call` (see [Places.call]) that answers the op `sheet` (args `context`, `content`: the current
/// name, `isUsername`: true). The default menu page shows its edit-name button only while it is filled,
/// and any page that replaces it reaches the same editor through this one key.
const String userEditPlace = 'user.edit';

/// True when a feature replaced the base menu page.
bool menuPageReplaced() => Places.entries(menuPagePlace).isNotEmpty;

/// Draws [menuHeaderPlace].
class MenuHeaderSlot extends StatelessWidget {
  const MenuHeaderSlot({super.key});

  @override
  Widget build(BuildContext context) {
    final children = <Widget>[
      for (final entry in Places.entries(menuHeaderPlace))
        if (entry.get<PlaceWidgetBuilder>('builder') case final builder?)
          builder(context, const <String, Object?>{}),
    ];
    if (children.isEmpty) return const SizedBox.shrink();
    return Column(mainAxisSize: MainAxisSize.min, children: children);
  }
}

/// Draws the header-action registry: small buttons beside the name, nothing while none is registered.
class MenuActionsSlot extends StatelessWidget {
  const MenuActionsSlot({super.key});

  @override
  Widget build(BuildContext context) => const ProfileHeaderActions();
}
