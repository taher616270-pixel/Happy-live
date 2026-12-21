import 'package:flutter/widgets.dart';

import 'chat_message.dart';
import 'seat_model.dart';

/// What the room knows about ONE member, handed to every slot builder that is about a person (a seat, a message, a row of the
/// member list). [attributes] is whatever your app published for that member (an avatar, a frame, a badge, any key you chose):
/// the kit does not interpret it, so a slot can draw anything from it.
@immutable
class UTDMemberData {
  const UTDMemberData({
    required this.id,
    required this.name,
    this.role,
    this.attributes = const {},
    this.isLocal = false,
    this.isSpeaking = false,
    this.isMuted = false,
    this.seatIndex,
  });

  /// The member's identity in the room.
  final String id;

  /// The display name (the `name` attribute, else the participant's name, else [id]).
  final String name;

  /// `host`, `admin`, `guest`, `audience`..., or null when unknown.
  final String? role;

  /// Everything the app published for this member.
  final Map<String, String> attributes;

  /// True for the person using this device.
  final bool isLocal;

  final bool isSpeaking;

  /// True when the member's microphone is off.
  final bool isMuted;

  /// The seat the member occupies, or null when not seated.
  final int? seatIndex;

  bool get isSeated => seatIndex != null;
}

/// The data of one seat for the seat slots.
@immutable
class UTDSeatSlotData {
  const UTDSeatSlotData({
    required this.seat,
    required this.size,
    this.member,
    this.isHostSeat = false,
  });

  /// The seat (index, lock state, reservation, the occupant's attributes).
  final SeatState seat;

  /// The full seat slot, the same value the seat builders receive.
  final double size;

  /// The occupant, or null when the seat is empty or locked.
  final UTDMemberData? member;

  /// True for the seat reserved for the host.
  final bool isHostSeat;

  int get index => seat.index;
  bool get isEmpty => seat.isEmpty;
  bool get isLocked => seat.isLocked;
  bool get isOccupied => seat.isOccupied;
}

/// The data of one chat line for the message slot.
@immutable
class UTDMessageSlotData {
  const UTDMessageSlotData({
    required this.message,
    this.sender,
    this.isMine = false,
    this.isSystem = false,
  });

  final UTDChatMessage message;

  /// The member who wrote it, when they are still in the room (their attributes are the sender's own); null when they left,
  /// or when the line came from your own backend.
  final UTDMemberData? sender;

  /// True when this device wrote it.
  final bool isMine;

  /// True for a line the room itself wrote (a promotion, a demotion...).
  final bool isSystem;
}

/// What the member list gives a row.
@immutable
class UTDMemberSlotData {
  const UTDMemberSlotData({required this.member, this.actions = const [], this.onTap});

  final UTDMemberData member;

  /// The moderation actions the default row would show (empty for a member you cannot manage). Put them in your row to keep them.
  final List<Widget> actions;

  final VoidCallback? onTap;
}

/// What the page-level slots (the front and back layers of the whole page, and the free area) are given.
@immutable
class UTDPageSlotData {
  const UTDPageSlotData({
    this.local,
    this.memberCount = 0,
    this.seatedCount = 0,
    this.seatCount = 0,
    this.roomId = '',
  });

  /// The person using this device, with the attributes your app published for them.
  final UTDMemberData? local;

  /// Everyone in the room, seated or not.
  final int memberCount;

  final int seatedCount;
  final int seatCount;
  final String roomId;
}

/// Wraps the whole seat (the avatar, the name, the overlays). [seat] is what the kit would draw; return it inside your own widget.
typedef UTDSeatContainerSlotBuilder = Widget Function(BuildContext context, UTDSeatSlotData data, Widget seat);

/// A layer drawn over (front) or under (back) a seat. Return null for nothing. It is a decoration: it does not receive taps.
typedef UTDSeatLayerSlotBuilder = Widget? Function(BuildContext context, UTDSeatSlotData data);

/// One chat line. Return null to keep the default bubble.
typedef UTDMessageSlotBuilder = Widget? Function(BuildContext context, UTDMessageSlotData data);

/// One row of the member list. Return null to keep the default row.
typedef UTDMemberSlotBuilder = Widget? Function(BuildContext context, UTDMemberSlotData data);

/// A page-level layer or the free area. Return null for nothing.
typedef UTDPageSlotBuilder = Widget? Function(BuildContext context, UTDPageSlotData data);

/// Every slot of the room in one value (the config builds it from its builders).
@immutable
class UTDRoomSlots {
  const UTDRoomSlots({
    this.seatContainer,
    this.seatFront,
    this.seatBack,
    this.message,
    this.member,
    this.pageFront,
    this.pageBack,
    this.emptyArea,
  });

  final UTDSeatContainerSlotBuilder? seatContainer;
  final UTDSeatLayerSlotBuilder? seatFront;
  final UTDSeatLayerSlotBuilder? seatBack;
  final UTDMessageSlotBuilder? message;
  final UTDMemberSlotBuilder? member;
  final UTDPageSlotBuilder? pageFront;
  final UTDPageSlotBuilder? pageBack;
  final UTDPageSlotBuilder? emptyArea;

  /// Whether a seat has any slot at all (when none, the seat is drawn exactly as before, with no extra widget).
  bool get hasSeatSlots => seatContainer != null || seatFront != null || seatBack != null;

  @override
  bool operator ==(Object other) =>
      other is UTDRoomSlots &&
      seatContainer == other.seatContainer &&
      seatFront == other.seatFront &&
      seatBack == other.seatBack &&
      message == other.message &&
      member == other.member &&
      pageFront == other.pageFront &&
      pageBack == other.pageBack &&
      emptyArea == other.emptyArea;

  @override
  int get hashCode =>
      Object.hash(seatContainer, seatFront, seatBack, message, member, pageFront, pageBack, emptyArea);
}
