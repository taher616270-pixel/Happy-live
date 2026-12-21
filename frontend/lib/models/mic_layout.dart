import 'dart:math';

class MicSeat {
  final String label;
  final bool big;
  const MicSeat(this.label, {this.big = false});
}

class MicLayout {
  final String id;
  final int count;
  final List<List<MicSeat?>> rows;

  const MicLayout({required this.id, required this.count, required this.rows});

  int get maxCols => rows.map((row) => row.length).reduce(max);

  /// Star layouts (m20) draw the Star seat look: gold speaking rings,
  /// a permanent mic badge and «No.N» labels.
  bool get isStar => id == 'm20';

  int seatNumber(MicSeat seat) {
    final value = int.tryParse(seat.label);
    if (value != null) return value;
    if (seat.label == 'S1') return count - 1;
    if (seat.label == 'S2') return count;
    throw StateError('Unknown microphone seat label: ${seat.label}');
  }
}

List<MicSeat?> _seats(int from, int to, {bool big = false}) =>
    [for (var i = from; i <= to; i++) MicSeat('$i', big: big)];

/// The TGParty room modes (RoomModeService catalog), drawn exactly as
/// the file lays them out. Seat 1 is the host: alone in the middle of
/// the first row in the classic 9 and in the 22 (where seat 2 sits at
/// the left end of the host's row, as in the reference picture).
/// Rows are in code order (start → end, right → left in Arabic);
/// a null cell keeps its column empty.
final List<MicLayout> kMicLayouts = [
  // Classic 9 (topCenter, the default): host alone, then 2-5, 6-9.
  MicLayout(id: 'm9', count: 9, rows: [
    [const MicSeat('1', big: true)],
    _seats(2, 5),
    _seats(6, 9),
  ]),
  // 22 seats: host in the middle of the first row, seat 2 at its
  // left end, then four rows of five (3-7, 8-12, 13-17, 18-22).
  MicLayout(id: 'm22', count: 22, rows: [
    [null, null, const MicSeat('1', big: true), null, const MicSeat('2')],
    _seats(3, 7),
    _seats(8, 12),
    _seats(13, 17),
    _seats(18, 22),
  ]),
  // Party 16: 4 rows of 4.
  MicLayout(id: 'm16', count: 16, rows: [
    _seats(1, 4),
    _seats(5, 8),
    _seats(9, 12),
    _seats(13, 16),
  ]),
  // 12 seats: 3 rows of 4.
  MicLayout(id: 'm12', count: 12, rows: [
    _seats(1, 4),
    _seats(5, 8),
    _seats(9, 12),
  ]),
  // 8 seats (Arab Majlis / CP): 2 rows of 4.
  MicLayout(id: 'm8', count: 8, rows: [_seats(1, 4), _seats(5, 8)]),
  // Date: a centered pair.
  MicLayout(id: 'm2', count: 2, rows: [
    [const MicSeat('1', big: true), MicSeat('2', big: true)],
  ]),
  // Star 20: 4 rows of 5 in the Star seat look.
  MicLayout(id: 'm20', count: 20, rows: [
    _seats(1, 5),
    _seats(6, 10),
    _seats(11, 15),
    _seats(16, 20),
  ]),
];

/// Older Happy Live layouts and TGParty mode ids/names resolve to the
/// nearest TGParty mode. In particular a stored m24 room draws as the
/// 22-seat mode of the reference picture; anyone seated above the
/// mode's count is shown by the room in an overflow row, never lost.
const Map<String, String> _aliases = {
  // Legacy Happy Live layouts.
  'm10': 'm9',
  'm10b': 'm9',
  'm10c': 'm9',
  'm14': 'm16',
  'm15': 'm16',
  'm24': 'm22',
  // TGParty mode ids (RoomModeService) and names.
  '1': 'm16',
  'party': 'm16',
  '2': 'm12',
  'seats12': 'm12',
  '3': 'm9',
  'topcenter': 'm9',
  'cinema': 'm9',
  '5': 'm9',
  '6': 'm2',
  'date': 'm2',
  'seats2': 'm2',
  '7': 'm22',
  'seats22': 'm22',
  '8': 'm8',
  'eight': 'm8',
  '9': 'm8',
  'seats8': 'm8',
  '10': 'm20',
  'star20': 'm20',
  '11': 'm20',
  'star30': 'm20',
  '12': 'm20',
  'star40': 'm20',
};

MicLayout micLayoutById(String id) {
  final normalized = id.trim().toLowerCase();
  final resolved = _aliases[normalized] ?? normalized;
  return kMicLayouts.firstWhere(
    (layout) => layout.id == resolved,
    // The classic 9 is the TGParty default mode.
    orElse: () => kMicLayouts.first,
  );
}
