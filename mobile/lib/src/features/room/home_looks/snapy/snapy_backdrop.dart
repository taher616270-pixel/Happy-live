import 'package:general/src/core/index.dart';
import 'package:general/src/core/ui/theme_header.dart';
import 'package:general/src/features/room/home_looks/snapy/snapy_colors.dart';

/// What the Snapy home sits on: the page colour of the palette, and over its top the header of the theme (the one `ThemeHeader` every page draws: the file the theme brings, melting into the
/// page), from the first pixel of the screen so it runs under the status bar. The scaffold above it paints nothing.
class SnapyBackdrop extends StatelessWidget {
  const SnapyBackdrop({super.key, required this.child});

  final Widget child;

  /// What the header holds under the status bar, in dp: the tab words, the search capsule and the gaps. The picture is shown whole down to here (the ink on it was measured there)
  /// and melts into the page after it.
  static const double headerContent = 104;

  /// The melt after the header, in screen widths.
  static const double meltInWidths = 0.2;

  @override
  Widget build(BuildContext context) {
    final c = snapyColors();
    final solid = MediaQuery.paddingOf(context).top + headerContent;
    final height = solid + MediaQuery.sizeOf(context).width * meltInWidths;
    return ColoredBox(
      color: c.page,
      child: Stack(
        children: [
          PositionedDirectional(
            top: 0,
            start: 0,
            end: 0,
            child: KeyedSubtree(
              key: const ValueKey('snapy_wash'),
              child: ThemeHeader(height: height, solidUntil: solid, fadeTo: c.page),
            ),
          ),
          child,
        ],
      ),
    );
  }
}
