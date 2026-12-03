import 'dart:math' as math;

import 'package:general/src/components/person_look/avatar_overlay_metrics.dart';
import 'package:general/src/features/room/api.dart';
import 'package:general/src/features/room/room.dart';

/// Derives every seat sub-element dimension from a single seat size, so seats,
/// avatars, frames, names, mute icons, charisma badges and index labels stay
/// proportional in every room mode and on every device.
///
/// The seat size itself comes from `UTDRoomMode.computeSeatSize`, which already
/// scales with the device. Therefore **every value here is device-real logical
/// px** and callers MUST NOT re-apply ScreenUtil (`.w`/`.h`/`.r`). Fonts must be
/// applied via `TextStyle.copyWith(fontSize: ...)` rather than the `.size()`
/// (`.sp`) extension, otherwise the device scaling is applied twice.
class SeatMetrics {
  /// The full seat slot size.
  final double seat;

  /// The avatar diameter (the kit lays the avatar out at `seat * 0.7`).
  final double avatar;

  const SeatMetrics._(this.seat, this.avatar);

  /// The single source of truth for how big the avatar/circle is relative to
  /// the seat slot. EVERY seat state (occupied avatar, empty, locked) derives
  /// its diameter from this one constant, so the three can never drift apart —
  /// change it here to resize all of them together.
  static const double avatarRatio = 0.7;

  /// Breathing room kept between a capped frame and the neighbour's name.
  static const double frameMargin = 2;

  /// Build from the full seat slot size — the canonical entry point. The kit
  /// hands every seat builder (avatar/empty/locked) the full slot, so all three
  /// go through here and get the identical [avatar] diameter.
  ///
  /// [scale] is the variant's `AppRoomSpec.seatScale`: it shrinks (or grows)
  /// the circle inside the SAME slot, so the slot and its centre never move.
  ///
  /// [cell] is the distance between neighbouring seat centres in a dense mode
  /// (`null` = unconstrained). The frame is [AvatarOverlayMetrics.ratio] times
  /// the photo, so in a tight mode the photo is capped until the frame, and the
  /// name hanging under it, still fit the cell without touching the neighbour:
  /// `frame <= 2 * cell - seat` (half a seat of name on each side).
  factory SeatMetrics.forSeat(
    double seatSize, {
    double scale = 1.0,
    double? cell,
  }) {
    var avatar = seatSize * avatarRatio * scale;
    if (cell != null) {
      avatar = math.min(
        avatar,
        (2 * cell - seatSize - frameMargin) / AvatarOverlayMetrics.ratio,
      );
    }
    return SeatMetrics._(seatSize, avatar);
  }

  /// [SeatMetrics.forSeat] for the seat the room is showing right now: the
  /// occupied, empty and locked seats all come through here so they stay the
  /// same size in every mode.
  factory SeatMetrics.forRoomSeat(double seatSize, {double scale = 1.0}) {
    final modeId = RoomData.instance.utdController?.currentMode.value.id;
    return SeatMetrics.forSeat(
      seatSize,
      scale: scale,
      // The majlis (8) leaves a gap between seats; couples (9) sit two to a couch, edge to edge: each mode addon
      // registers its own cell in roomSeatCellFactors.
      cell: roomSeatCellFactors[modeId] == null
          ? null
          : seatSize * roomSeatCellFactors[modeId]!,
    );
  }

  /// Build from an avatar diameter (used by sub-elements that only know the
  /// avatar size, e.g. the charisma/mic overlays).
  factory SeatMetrics.forAvatar(double avatarDiameter) =>
      SeatMetrics._(avatarDiameter / avatarRatio, avatarDiameter);

  /// Frame box around the avatar: the app-wide avatar/frame ratio, the same as
  /// the profile page, so a frame fits the photo identically everywhere.
  double get frame => AvatarOverlayMetrics.overlayFor(avatar);

  /// Display-name font size (was a fixed `8`).
  double get nameFont => (avatar * 0.15).clamp(7.0, 13.0);

  /// The name's line box, as a multiple of its font size. Fixed so the label
  /// block has the same height on every font and fits above the next row.
  static const double nameLineHeight = 1.15;

  /// The gap between the avatar's lower edge and the name (or the index label
  /// of an empty/locked seat) under it.
  double get labelGap => avatar * 0.06;

  /// The party seat's gap under the circle (owner decision 11-24, Khaled's spec): 6 dp, and no less than 2 dp in a seat too small for it (a tenth of the seat).
  double get partyLabelGap => math.max(2.0, math.min(6.0, seat * 0.1));

  /// The line under the face of the party seat (the name or the number, and the role mark): a fixed 16 dp for every seat, so a seat with a mark does not sit lower than its neighbours.
  static const double partyLineHeight = 16;

  /// The gap under the face for the look being drawn: the party seat's, or the base one.
  double labelGapFor({required bool party}) => party ? partyLabelGap : labelGap;

  /// Clear space between the lower edge of a worn frame and the name under it (owner order 11-29: the name was stuck to the frame).
  static const double frameNameGap = 3;

  /// Clear space between the name line and the charisma badge under it, in every look that stacks them.
  static const double nameBadgeGap = 3;

  /// The gap between the rows of the kit's own grid (it was the kit's 5): the room for a name clear of a frame, which hangs [frameReach] under the face.
  static const double gridRowSpacing = 38;

  /// How far a worn frame hangs below the face: its box is [AvatarOverlayMetrics.ratio] times the photo, centred on it.
  double get frameReach => (frame - avatar) / 2;

  /// The gap from the face's lower edge to the name: the base one, or, while a frame hangs on the face, the frame's reach plus [frameNameGap]
  /// (measured from the frame's edge, not the photo's, so a big winged frame never touches the name).
  double nameGapFor({required bool party, required bool framed}) =>
      framed ? math.max(labelGapFor(party: party), frameReach + frameNameGap) : labelGapFor(party: party);

  /// The party seat's mute disc: a third of the face, never under 14 dp, so the white crossed mic on it reads.
  double get partyMicCircle => math.max(14.0, avatar * 0.36);

  /// Top of the label block under the avatar, measured from the slot's top.
  /// The avatar stays centred in the slot, so its lower edge is at
  /// `(seat + avatar) / 2`; the name always starts below it, so nothing drawn
  /// on the face (charisma badge, mute badge) can reach the name.
  double get labelTop => (seat + avatar) / 2 + labelGap;

  /// Inset of the avatar's bounding square from the slot edges. Badges drawn
  /// on the face (mute, base charisma) anchor to it instead of the slot's
  /// edges, which lie below the face where the name is.
  double get avatarInset => (seat - avatar) / 2;

  /// Height of the compact charisma badge: the level image, or the stacked
  /// look's heart pill.
  double get charismaStackedHeight => charismaFont * 1.5;

  /// Name is capped to the slot width so long names never bleed into neighbours.
  double get nameMaxWidth => seat;

  /// White mute-indicator circle, bottom-right of the avatar.
  double get micCircle => avatar * 0.26;

  /// The mute glyph inside the circle (replaces a fixed `Image.asset(scale: 7)`).
  double get micInner => micCircle * 0.6;

  /// Charisma badge total/count font (was fixed `9`/`10`).
  double get charismaFont => (avatar * 0.16).clamp(8.0, 13.0);

  /// Charisma heart icon (was a fixed `10`).
  double get charismaIcon => avatar * 0.18;

  /// Gap between the heart icon and the count (was a fixed `3.wBox`).
  double get charismaGap => avatar * 0.05;

  /// Empty/locked seat index label font (was a fixed `12`).
  double get indexFont => (seat * 0.15).clamp(9.0, 14.0);
}
