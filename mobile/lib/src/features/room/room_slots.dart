import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/slot_registry.dart';

/// The places the room offers to its addons and to the features that draw
/// into it. The room draws `registry.visible()` and names none of them.

/// A card at the top of the home rooms tab "mine" (the user's own room). The
/// feature draws it and re-fetches its own data when the tab is pulled down.
class HomeRoomsHeaderCard implements SlotEntry {
  const HomeRoomsHeaderCard({
    required this.id,
    required this.order,
    required this.builder,
    required this.refresh,
    this.feature,
  });

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;
  final WidgetBuilder builder;
  final void Function() refresh;
}

final SlotRegistry<HomeRoomsHeaderCard> homeRoomsHeaderCards =
    SlotRegistry<HomeRoomsHeaderCard>('home.rooms_header');

// ─────────────────────── Room cards ───────────────────────

/// A small badge on a room card (the lock and PK icons are drawn by the card
/// itself; a feature adds its own, e.g. "this room holds a lucky box").
/// [jsonKey] is the room payload key whose truth switches the badge on for a
/// room; [builder] draws it. The card never names the feature.
class RoomCardBadge implements SlotEntry {
  const RoomCardBadge({
    required this.id,
    required this.order,
    required this.jsonKey,
    required this.builder,
    this.feature,
  });

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;
  final String jsonKey;
  final Widget Function(BuildContext context) builder;
}

final SlotRegistry<RoomCardBadge> roomCardBadges =
    SlotRegistry<RoomCardBadge>('room.card_badge');

/// The ids of the badges a room payload switches on.
///
/// The badge comes from a field of the server's room payload ([RoomCardBadge.jsonKey]), so closing the
/// feature on the server does not hide it by itself: this reads every registered badge, ignoring the
/// server's feature table. Whether a badge is drawn is decided by the card, through
/// `roomCardBadges.visible()`, which does honour its [RoomCardBadge.feature].
Set<String> roomCardBadgeIds(Map<String, dynamic> json) => {
      for (final badge in roomCardBadges.all)
        if (json[badge.jsonKey] == true || json[badge.jsonKey] == 1) badge.id,
    };

/// The badges of [ids] the card actually draws: registered AND open on the server. The card's layout and its
/// icon both ask this, so a closed feature leaves neither a badge nor room for one.
List<RoomCardBadge> roomCardBadgesToDraw(Set<String> ids, {int? appBuild}) => [
      for (final badge in roomCardBadges.visible(appBuild: appBuild))
        if (ids.contains(badge.id)) badge,
    ];

/// The look of one row of the room information screen, handed to the sections that draw into it so a feature's row looks like the rows
/// around it without importing the room.
typedef RoomInfoRowBuilder = Widget Function({
  Key? key,
  required IconData icon,
  required String title,
  String? value,
  Widget? valueWidget,
  VoidCallback? onTap,
});

/// What the room information screen tells a section about the room it draws for.
class RoomSettingsSubject {
  const RoomSettingsSubject({
    required this.roomId,
    required this.isOwner,
    required this.row,
  });

  final int roomId;
  final bool isOwner;
  final RoomInfoRowBuilder row;
}

/// A block a feature adds to the room information screen (a row of the room's own, ...). The screen draws [RoomSettingsSection]s from
/// [roomSettingsSections] in order and names none of them; with none registered it draws its own rows only.
class RoomSettingsSection implements SlotEntry {
  const RoomSettingsSection({
    required this.id,
    required this.order,
    required this.feature,
    required this.builder,
  });

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;

  final Widget Function(BuildContext context, RoomSettingsSubject subject) builder;
}

final SlotRegistry<RoomSettingsSection> roomSettingsSections =
    SlotRegistry<RoomSettingsSection>('room.settings_section');
