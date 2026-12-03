import 'package:flutter/widgets.dart';
import 'package:general/src/features/room/presentation/room_controller.dart' show RoomData;
import 'package:utd_audio_room_kit/utd_audio_room_kit.dart' show UTDSeatContainerBuilder;

/// Seat rows laid out one under the other and PAINTED from the bottom row up: a worn frame rises into the row above, and the name and the charisma capsule of that
/// row are drawn over it, never under it (owner order 11-29; the kit's own grid and a plain Column paint the top row first, which put the next row's frame over
/// the labels). Every row is [rowHeight] tall, [gap] apart; what hangs under a seat overflows its row.
class SeatRows extends StatelessWidget {
  const SeatRows({super.key, required this.rows, required this.rowHeight, required this.gap, this.reservedAbove = 0});

  final List<Widget> rows;
  final double rowHeight;
  final double gap;

  /// What the mode draws above the rows (the 22 mode's top padding), taken off the room the rows get.
  final double reservedAbove;

  /// The room's top bar under the status bar, the gap under it, and what the chat and the bottom bar keep, at least (the Star grid's numbers).
  static const double topBarHeight = 67;
  static const double gridTopGap = 12;
  static const double chatReserve = 240;

  @override
  Widget build(BuildContext context) {
    final height = rows.length * rowHeight + (rows.length - 1) * gap;
    final grid = SizedBox(
      key: const ValueKey('seatRows'),
      width: double.infinity,
      height: height,
      child: Stack(
        clipBehavior: Clip.none,
        children: [
          for (var r = rows.length - 1; r >= 0; r--)
            Positioned(left: 0, right: 0, top: r * (rowHeight + gap), height: rowHeight, child: rows[r]),
        ],
      ),
    );
    // A screen too short to leave the chat and the bar their room gets the rows scrolling in their own space (the Star grid's rule), instead of overflowing.
    final screen = MediaQuery.sizeOf(context);
    final room = screen.height - MediaQuery.paddingOf(context).top - topBarHeight - gridTopGap - chatReserve - reservedAbove;
    if (height <= room) return grid;
    return SizedBox(key: const ValueKey('seatRowsScroll'), height: room < rowHeight ? rowHeight : room, child: SingleChildScrollView(child: grid));
  }
}

/// The container of a mode drawn as plain rows of seats (the kit's grid with the labels painted over the rows below): the seat size is the mode's own.
UTDSeatContainerBuilder seatRowsContainer(List<List<int>> rows, double gap) => (seats, seatAt) => Builder(
      builder: (context) {
        final mode = RoomData.instance.utdController?.currentMode.value;
        final seatSize = mode?.computeSeatSize(MediaQuery.sizeOf(context).width) ?? 80.0;
        return SeatRows(
          rowHeight: seatSize,
          gap: gap,
          rows: [
            for (final row in rows)
              Row(mainAxisAlignment: MainAxisAlignment.spaceAround, children: [for (final i in row) seatAt(i)]),
          ],
        );
      },
    );
