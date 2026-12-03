/// How a layout look draws the voice (party) room: the seats and the visitor strip in the header (the values of the look chosen for
/// `voice_rooms.room_layout`, see room_layout_looks.dart). Live rooms do not read it.
///
/// This is a value with defaults, not a nullable: the defaults are the room every client shares, so the classic layout is
/// `const AppRoomSpec()` and room code reads `roomLayoutSpec().x` with no fallback branch of its own.
///
/// Modes that draw their own seat art (cinema, date, majlis, couples) are not
/// re-skinned by this spec; see `seatRoomSpec()` in the room feature.
class AppRoomSpec {
  const AppRoomSpec({
    this.visitorsOnChairs = false,
    this.seatNameThenCharisma = false,
    this.seatScale = 1.0,
    this.seatNameFontStep = 1,
    this.showSeatNames = true,
    this.seatRoles = false,
  });

  /// Each visitor in the header strip sits on a small chair, with empty chairs
  /// filling the strip up to a minimum slot count.
  final bool visitorsOnChairs;

  /// The seat reads top to bottom: avatar, name, charisma. `false` keeps the
  /// charisma badge overlaid on the avatar's lower edge.
  final bool seatNameThenCharisma;

  /// Multiplier on the avatar diameter inside its seat slot. The slot itself
  /// (and so every seat centre other features aim at) is unchanged; a value
  /// below 1 draws smaller faces with wider gaps between them.
  final double seatScale;

  /// Added to the seat name's font size on top of the size the seat metrics
  /// derive, so the name can grow without resizing the seat. The base is one
  /// step above the metrics' size for every client (app#109); a variant sets
  /// the total step it wants, not an extra step on top of this one.
  final double seatNameFontStep;

  /// Whether the seat writes its occupant's name (and an empty seat its number) under it. A mode whose seats are too small for a name (the
  /// cinema's one row) draws the face only.
  final bool showSeatNames;

  /// The party seat's identity: a house beside the owner's name and a blue person beside an admin's, «Host» and its own chair on the empty seat of the
  /// owner, and the number of any other empty seat in the name's type. Off for the looks and modes that draw their own seat art.
  final bool seatRoles;
}
