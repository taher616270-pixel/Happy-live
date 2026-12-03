import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/presentation/component/seat_config/star_seat_look.dart';

/// The grid of a Star mode: the seats in rows, from the start side to the end and from the top down (the first is the host's), a cell of a share of the screen
/// width each, with no margin at the sides. Every row is painted over the one below it, so a frame that rises into the row above stays under that row's names. A screen too short to leave the chat and the bar their room gets the grid scrolling in its own space instead of the
/// chat losing its place (the bars stay where they are).
class StarSeatGrid extends StatelessWidget {
  const StarSeatGrid({super.key, required this.rows, required this.geometry, required this.seatBuilder});

  final List<List<int>> rows;
  final StarSeatGeometry geometry;
  final Widget Function(int seatIndex) seatBuilder;

  /// The room's top bar is this high under the status bar (95 dp from the top on a phone with a 28 dp status bar); the grid starts 12 dp under it.
  static const double topBarHeight = 67;
  static const double gridTopGap = 12;

  /// What the chat and the bottom bar keep, at least.
  static const double chatReserve = 240;

  @override
  Widget build(BuildContext context) {
    final screen = MediaQuery.sizeOf(context);
    final columns = rows.fold<int>(0, (m, r) => r.length > m ? r.length : m);
    final cellWidth = screen.width / columns;
    final cellHeight = cellWidth * geometry.cellHeight / geometry.cellWidth;
    final gridHeight = cellHeight * rows.length;
    final room = screen.height - MediaQuery.paddingOf(context).top - topBarHeight - gridTopGap - chatReserve;
    final shown = room < gridHeight ? (room < cellHeight ? cellHeight : room) : gridHeight;
    // The rows are painted from the bottom one up: a frame reaches up into the row above, and the names and capsules of that row are drawn over it.
    final grid = SizedBox(
      key: const ValueKey('starSeatGridRows'),
      width: screen.width,
      height: gridHeight,
      child: Stack(
        clipBehavior: Clip.none,
        children: [
          for (var r = rows.length - 1; r >= 0; r--)
            Positioned(
              left: 0,
              right: 0,
              top: r * cellHeight,
              height: cellHeight,
              child: Row(
                children: [
                  for (final index in rows[r]) SizedBox(width: cellWidth, height: cellHeight, child: seatBuilder(index)),
                ],
              ),
            ),
        ],
      ),
    );
    return Padding(
      padding: const EdgeInsets.only(top: gridTopGap), // ui-kit-ok the spec's 12 dp under the room's top bar
      child: shown < gridHeight
          ? SizedBox(key: const ValueKey('starSeatGridScroll'), height: shown, child: SingleChildScrollView(child: grid))
          : grid,
    );
  }
}
