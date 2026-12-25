library room_api;

export 'package:general/src/features/room/presentation/banners/banner_room_tap.dart'
    show openRoomFromBanner;

// The room's public engine: what an addon needs from "a room" and gets only from here (FEATURE.md).
export 'package:general/src/features/room/room_scene.dart';
export 'package:general/src/features/room/presentation/component/seat_config/seat_rows.dart' show SeatRows;
export 'package:general/src/features/room/presentation/component/seat_config/seat_metrics.dart' show SeatMetrics;
export 'package:general/src/features/room/room_keys.dart';
export 'package:general/src/components/utd_stream/room_cover_placeholder.dart';
export 'package:general/src/components/utd_stream/room_user_fields.dart' show RoomUserFields, RoomMyDataFields, RoomOwnedMyDataFields;
export 'package:general/src/components/utd_stream/my_room_entity.dart';
export 'package:general/src/components/utd_stream/my_room_model.dart';
export 'package:general/src/components/utd_stream/close_effect_entity.dart';
export 'package:general/src/components/utd_stream/now_room_entity.dart';
export 'package:general/src/features/room/room_user_row.dart';
export 'package:general/src/features/room/room_media_sync.dart' show RoomMediaSync, RoomMediaSyncs;
export 'package:general/src/features/room/room_slots.dart';
export 'package:general/src/features/room/engine/room_extra_data_listeners.dart';
export 'package:general/src/features/room/engine/room_message_processor.dart';
export 'package:general/src/features/room/engine/room_wire_routes.dart';
export 'package:general/src/features/room/engine/enter_room_hooks.dart';
export 'package:general/src/features/room/engine/equality_value_notifier.dart';
export 'package:general/src/features/room/engine/room_session.dart';
export 'package:general/src/features/room/engine/room_admin_permissions.dart';
export 'package:general/src/features/room/engine/room_layout_save.dart';
export 'package:general/src/features/room/engine/models/background_model.dart';
export 'package:general/src/features/room/engine/message_input.dart';
export 'package:general/src/features/room/engine/room_seat_map.dart';

import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/internal_slot.dart';
import 'package:general/src/features/room/presentation/room_controller.dart' show RoomData;
import 'package:utd_audio_room_kit/utd_audio_room_kit.dart'
    show SeatState, UTDParticipant, UTDRoomMode, UTDSeatContainerBuilder;
import 'package:general/src/features/room/engine/room_message_processor.dart';
import 'package:general/src/features/room/presentation/component/seat_config/seat_metrics.dart' show SeatMetrics;
import 'package:general/src/features/room/presentation/component/seat_config/seat_rows.dart' show seatRowsContainer;

/// What an overlay drawn over the room needs to know about it.
class RoomOverlayContext {
  const RoomOverlayContext({
    required this.roomId,
    required this.ownerId,
    required this.isHost,
    this.isLive = false,
  });

  final String roomId;
  final String ownerId;
  final bool isHost;

  /// The video (live) presentation of the room rather than the audio one.
  final bool isLive;
}

/// The room's lifecycle as an addon sees it. An addon sets up what it needs
/// when the user enters, and lets go of it on exit and on a full cleanup.
class RoomSessionHook {
  const RoomSessionHook({this.onEnter, this.onExit, this.cleanup});

  final void Function(String roomId)? onEnter;
  final void Function()? onExit;
  final void Function()? cleanup;
}

/// Layers drawn over the room (gift animation, music player, lucky-gift win).
final roomOverlaySlot = InternalSlotPlace<
    Widget Function(BuildContext context, RoomOverlayContext room)>(
  'room.overlay',
  parent: 'room',
);

/// The frame a mode draws around the room's chat list (the cinema's panel): gets the room's mode id and the list, gives the framed list, or
/// null when it is not its mode.
final roomChatFrameSlot = InternalSlotPlace<Widget? Function(BuildContext context, String? modeId, Widget child)>(
  'room.chat_frame',
  parent: 'room',
);

/// A button or row in the room's bottom bar and tools sheet.
final roomToolSlot = InternalSlotPlace<WidgetBuilder>(
  'room.tool',
  parent: 'room',
);

/// A handler for one RTM message type; the entry id is the message type.
final roomRtmHandlerSlot = InternalSlotPlace<
    void Function(CategorizedMessage message, BuildContext? context)>(
  'room.rtm_handler',
  parent: 'room',
);

/// Enter / exit / cleanup of the room session.
final roomSessionSlot = InternalSlotPlace<RoomSessionHook>(
  'room.session',
  parent: 'room',
);

/// What the room hands a seat mode so it can build its kit layout: the users on the seats, and the seat
/// widget creator adapted to the kit's (user, index) signature.
class RoomSeatModeKit {
  const RoomSeatModeKit();

  List<UTDParticipant> usersOf(List<SeatState> seats) => seats
      .where((s) => s.occupantUserId != null)
      .map((s) => UTDParticipant(id: s.occupantUserId!, name: ''))
      .toList();

  /// The mode's rows as seats painted from the bottom row up, with the room under each row for a name clear of a frame.
  UTDSeatContainerBuilder rowsContainer(List<List<int>> rows) => seatRowsContainer(rows, SeatMetrics.gridRowSpacing);

  Widget Function(UTDParticipant, int) creatorOf(
          Widget Function(int) seatCreator) =>
      (user, seatIndex) => seatCreator(seatIndex);
}

/// A seat layout of the room, one per addon: the entry id is the mode id (`rooms.mode`), the builder gives the
/// kit's mode (seat count, rows, container and background). The default layout (3) is the room's own; every other
/// mode exists only while its addon is installed.
final roomSeatModeSlot =
    InternalSlotPlace<UTDRoomMode Function(RoomSeatModeKit kit)>(
  'room.seat_mode',
  parent: 'room',
);

/// What an addon drawing on a seat is told: whose seat it is and the size of the avatar on it.
class RoomSeatContext {
  const RoomSeatContext({required this.userId, required this.avatarSize, this.stacked = false, this.party = false, this.compact = false, this.levelWidth, this.diamond = false});

  final String userId;
  final double avatarSize;

  /// The seat uses the stacked look (avatar, name, badge top to bottom).
  final bool stacked;

  /// The seat wears the party look (`AppRoomSpec.seatRoles`): the charisma capsule is the party's (black 42%, a pink heart, 12 sp) instead of the mico pill.
  final bool party;

  /// The party capsule of a dense mode (Star 40): 4 dp of padding and 2 dp before the count, so a count like 4.6k stays in the narrow column.
  final bool compact;

  /// The width the seat has for the picture of the charisma level, when it does not follow the face (the Star modes' narrow columns, where a worn frame makes
  /// the face smaller); null lets the badge take it from [avatarSize].
  final double? levelWidth;

  /// No longer set by the rooms: [levelWidth] took its place. It stays, false, so an app built with an older charisma addon that reads it still compiles.
  @Deprecated('The rooms no longer set it; read levelWidth. It will be removed in a later version.')
  final bool diamond;
}

/// A layer over the seat's avatar (a shown emoji). It fills the seat: return a `Positioned.fill`.
final roomSeatOverlaySlot = InternalSlotPlace<Widget Function(BuildContext context, RoomSeatContext seat)>(
  'room.seat_overlay',
  parent: 'room',
);

/// Where in the bottom bar an addon's button sits: `actions` is the row after the chat button of the new look; `beforeMic` and
/// `afterMic` are the two sides of the microphone button of the default look.
enum RoomBarAnchor { actions, beforeMic, afterMic }

/// What a bottom-bar button is told about the viewer.
class RoomBarContext {
  const RoomBarContext({required this.isOwner, required this.isOnSeat});

  final bool isOwner;
  final bool isOnSeat;
}

/// A button an addon puts in the room's bottom bar. [newLook] / [defaultLook] say where it sits in each of the bar's two
/// layouts (null: not in that layout); [build] returns the button, or null when the viewer should not see it now.
class RoomBarButton {
  const RoomBarButton({this.newLook, this.defaultLook, this.rebuildOn, this.staysInCompactBar = false, this.keepsBarPlace = false, required this.build});

  /// True: when the bar has no room for every button, this one leaves it last (the games: the client looks for them in the bar), and once it
  /// has left it is the first tile of the tools sheet, with a mark. The others leave from the last one, and are tiles after the tools.
  final bool keepsBarPlace;

  /// True: in a compact bottom bar (the mico room) this button stays in the bar, before the microphone; the others are tiles of the tools sheet. A tool that has a button
  /// in the bar has no tile in the sheet.
  final bool staysInCompactBar;

  /// What tells the bar to build again (a button whose [build] answer changes while the room is open: null now, a widget later). Null: nothing.
  final Listenable Function()? rebuildOn;

  final RoomBarAnchor? newLook;
  final RoomBarAnchor? defaultLook;
  final Widget? Function(BuildContext context, RoomBarContext viewer) build;
}

final roomBarButtonSlot = InternalSlotPlace<RoomBarButton>(
  'room.bar_button',
  parent: 'room',
);

/// Something that runs in the room and cannot run next to another such thing (the PK, the charisma, the cinema). Each addon
/// registers its own; before starting one, the room asks which one is running and tells the owner to close it first.
class RoomActivity {
  const RoomActivity({required this.running, required this.closeFirstMessage, this.cantKeepMessage});

  /// What the owner is told when he tries to minimize (keep) the room now because of this activity, or null when it does not block it.
  final String? Function()? cantKeepMessage;

  /// The activity is on now.
  final bool Function() running;

  /// What the owner is told when he starts another activity: "close this one first" (already translated).
  final String Function() closeFirstMessage;
}

final roomActivitySlot = InternalSlotPlace<RoomActivity>(
  'room.activity',
  parent: 'room',
);

/// The activity running now other than [exceptId], or null: what a starter checks before it starts.
RoomActivity? runningRoomActivity({String? exceptId}) {
  for (final e in roomActivitySlot.visible()) {
    if (e.id != exceptId && e.builder.running()) return e.builder;
  }
  return null;
}

/// A badge under or on a seat's avatar (the charisma tier). Fill what the seat tells you; the seat places it.
final roomSeatBadgeSlot = InternalSlotPlace<Widget Function(BuildContext context, RoomSeatContext seat)>(
  'room.seat_badge',
  parent: 'room',
);

/// The message that stops the owner from keeping (minimizing) the room now, from the running activities; null when none does.
String? roomCantKeepMessage() {
  for (final e in roomActivitySlot.visible()) {
    final text = e.builder.cantKeepMessage?.call();
    if (text != null) return text;
  }
  return null;
}

/// What a card of the mic-mode selector is told: the room, and a way to close the selector before it acts.
class RoomModeCardContext {
  const RoomModeCardContext({required this.roomId, required this.closeSheet});

  final String roomId;
  final VoidCallback closeSheet;
}

/// A card of the mic-mode selector that is not a seat layout (the cinema, the PK). Return null to show no card now.
/// An entry whose id is a seat-mode id takes that mode out of the plain seat-mode cards.
final roomModeCardSlot = InternalSlotPlace<Widget? Function(BuildContext context, RoomModeCardContext room)>(
  'room.mode_card',
  parent: 'room',
);

/// A member joined the room (his id): an addon that holds state of the room (the video's position) brings him up to date.
final roomParticipantJoinedSlot = InternalSlotPlace<Future<void> Function(String participantId)>(
  'room.participant_joined',
  parent: 'room',
);

/// What an addon scoring the room's gifts (the PK bars) tells the gift frame: whether it counts now, and the credit of a gift.
class RoomGiftScorer {
  const RoomGiftScorer({required this.running, required this.credit});

  final bool Function() running;
  final void Function(List<String> receiverIds, int value) credit;
}

final roomGiftScorerSlot = InternalSlotPlace<RoomGiftScorer>(
  'room.gift_scorer',
  parent: 'room',
);

/// A layer under the room's seats, over its background (the PK's backdrop). The entry watches what it needs itself.
final roomBackdropSlot = InternalSlotPlace<Widget Function(BuildContext context)>(
  'room.backdrop',
  parent: 'room',
);

/// The widget the room puts at the top of its seat layout (the PK bar). The first visible entry is drawn.
final roomSeatTopSlot = InternalSlotPlace<Widget Function(BuildContext context)>(
  'room.seat_top',
  parent: 'room',
);

/// Layers an addon puts over the room's foreground, with the room's ticker for its animations. Entries return what to add to the
/// foreground's stack (positioned layers, or a zero-size listener).
final roomForegroundSlot = InternalSlotPlace<List<Widget> Function(BuildContext context, TickerProvider vsync)>(
  'room.foreground',
  parent: 'room',
);

/// The room was entered (its data is in `RoomData.instance.room`): an addon that holds state of the room reads it (a PK in progress).
final roomEnteredSlot = InternalSlotPlace<void Function(TickerProvider vsync, BuildContext context)>(
  'room.entered',
  parent: 'room',
);

/// What an empty seat shows instead of its plain face (the PK's team colours): [listenable] tells it to redraw, [face] gives the
/// face or null for the plain one.
class RoomEmptySeatFace {
  const RoomEmptySeatFace({required this.listenable, required this.face});

  final Listenable listenable;
  final Widget? Function(BuildContext context, int seatIndex) face;
}

final roomEmptySeatFaceSlot = InternalSlotPlace<RoomEmptySeatFace>(
  'room.empty_seat_face',
  parent: 'room',
);

/// A mode whose seats sit in a cell bigger (or exactly as big) than the seat: mode id -> cell size as a multiple of the seat
/// size. The seat metrics of the room read it; a mode that is not here uses the plain seat. A mode addon adds its own.
final Map<String, double> roomSeatCellFactors = <String, double>{};

/// A mode that draws its own seats, whole: the empty, the locked and the occupied seat come from it, with its own fixed colours, and not from the room's
/// layout look (the theme). Mode id -> look; a mode that is not here keeps the room's seats. A mode addon adds its own.
abstract class RoomSeatLook {
  const RoomSeatLook();

  Widget empty(BuildContext context, {required int index});
  Widget locked(BuildContext context, {required int index});
  Widget occupied(BuildContext context, {required String userId, required Map<String, String> attributes});
}

final Map<String, RoomSeatLook> roomSeatLooks = <String, RoomSeatLook>{};

/// Extra content in the room header (gift totals, ranking).
final roomHeaderSlot = InternalSlotPlace<WidgetBuilder>(
  'room.header',
  parent: 'room',
);

/// How the room changes its background. The room itself only reads the current
/// one from its payload (`room.roomBackground`); the picker, the paid upload
/// and the owner's list belong to the room-backgrounds addon, which registers
/// its picker here. With no entry the room has no "Theme" tool.
class RoomBackgroundsPicker {
  const RoomBackgroundsPicker({required this.build});

  /// The sheet the room opens for [ownerId] (the owner of the room).
  final Widget Function(BuildContext context, String ownerId) build;
}

/// Backgrounds pickers added by addons (the entry id): `picker`.
final roomBackgroundsSlot = InternalSlotPlace<RoomBackgroundsPicker>(
  'room.backgrounds',
  parent: 'room',
);

/// How the room wears a seat shape from the user's bag (ware type 31: the open seat picture and the closed one). The room only draws the seats from `mic_images` of
/// its payload; the list of the shapes the owner holds and the use of one on the room belong to the room-backgrounds addon, which registers its picker here. With
/// no entry the room has no "Seat" tool.
class RoomSeatsPicker {
  const RoomSeatsPicker({required this.build});

  /// The sheet the room opens for the room [roomId] of [ownerId] (the owner of the room): the shapes the owner holds, and the use of one (`POST seats/{id}/use`).
  final Widget Function(BuildContext context, String roomId, String ownerId) build;
}

/// Seat pickers added by addons (the entry id): `picker`.
final roomSeatsSlot = InternalSlotPlace<RoomSeatsPicker>(
  'room.seats',
  parent: 'room',
);

/// The sender's balance after a gift, straight off the frame that spent it: the gifts feature tells the room, the room shows it.
void roomSetMyCoins(String coins) => RoomData.instance.myCoins.value = coins;
