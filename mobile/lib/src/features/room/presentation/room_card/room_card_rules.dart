import 'package:general/src/features/room/api.dart';
import 'package:general/src/features/room/presentation/room_card/room_card_svga_ring.dart';
import 'package:general/src/core/base/look.dart';
import 'package:general/src/features/room/home_looks/home_looks.dart' show roomsHomePoint;
import 'package:general/src/features/room/room_constants.dart';
import 'package:general/src/features/room/room_slots.dart';
import 'package:general/src/features/room/room_strings.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/domain/entities/room_entity.dart';

/// The one place that answers "does this room card element show?".
///
/// The four themes are free to disagree about WHERE a badge sits, how big it
/// is and what colour it paints. They are NOT free to disagree about WHETHER
/// it shows for a given room — every card that drifted did so because it wrote
/// its own condition next to its own chrome.
abstract final class RoomCardRules {
  /// A room with no agency has no agency badge. Naqi used to print the
  /// "No Agency" placeholder chip on every independent room.
  static bool showAgency(RoomEntity room) =>
      (room.agency?.name ?? '').trim().isNotEmpty;

  static bool showDescription(RoomEntity room) =>
      (room.roomDescription ?? '').trim().isNotEmpty;

  /// True when the server sent a level-badge image. A card whose theme has no
  /// empty-state for the badge simply draws nothing.
  static bool hasLevelImage(RoomEntity room) =>
      (room.roomLevelImage ?? '').isNotEmpty;

  /// True while the rooms home is the classic one (no home look chosen). The podium cards without a flag and the moving flame before the visitors
  /// count are the classic home's; the other themes (Naqi, Asri, Zujaji, Mico) keep what they draw. Read where the widget builds.
  static bool get isClassicHome => Look.idOf(roomsHomePoint) == null;

  /// The country flag of a card. The three podium cards (TOP1, TOP2, TOP3: the ones that wear a rank frame) of the classic home draw none;
  /// every other card keeps it.
  static bool showFlag({int? rank, bool isShowSVGA = false}) => !(isClassicHome && isShowSVGA && RoomCardSvgaRing.assetForPlace(rank) != null);

  static bool isLive(RoomEntity room) => room.streamType == 'live';

  /// The pill text of a voice room's card: the name of the room's mode (the one the owner typed in the panel, else the mode's own
  /// translated name), so a Majlis room reads Majlis. A mode with no name (the default layout) is Classic.
  static String voiceRoomLabel(RoomEntity room) {
    final id = (room.mode ?? '').trim();
    final meta = RoomConstants.roomModeMetaFor(id);
    if (meta != null && meta.hasName) return meta.name;
    for (final entry in roomSeatModeSlot.visible()) {
      if (entry.id != id) continue;
      final name = entry.builder(const RoomSeatModeKit()).displayName;
      if (name != null && name.isNotEmpty) return name.tr();
    }
    return RoomStrings.classic.tr();
  }

  static bool showOwnerAvatar(RoomEntity room) =>
      (room.ownerImage ?? '').trim().isNotEmpty ||
      (room.ownerName ?? '').trim().isNotEmpty;

  /// Lock / PK / a feature badge: true only when one of them is really drawn (a badge of a feature the server
  /// closed is not), so the card never reserves room for an icon that is not there.
  static bool showLockPk(RoomEntity room) =>
      (room.passwordStatus ?? false) ||
      roomCardBadgesToDraw(room.badges).isNotEmpty;
}
