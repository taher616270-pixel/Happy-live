import 'package:general/src/core/index.dart';

/// A dark veil over the top of a board's picture, under the title, the tabs and the period pills. The pictures run from near white to gold
/// and the ink written over them is white in every look: it read 1.1 to 3:1 on the first hall and the gold of the wealth board. Over this
/// veil the worst picture there can be (white itself) still gives that ink 5:1. It is the kit's own scrim colour at the strength that
/// guarantees it, solid under the three rows and fading out below them so the podium keeps its picture.
class RankHeaderScrim extends StatelessWidget {
  const RankHeaderScrim({super.key});

  /// How strong the veil is where the header is: with the scrim colour, 0.62 over white leaves the title and the arrow (3:1) readable; the tab rows (the kit's onMedia kind) paint no band of their own.
  static const double strength = 0.62;

  /// Where the veil stops being solid: under the status bar, the title bar, the tab row (32) and the period pills (15 + 40).
  static double solidHeight(BuildContext context) =>
      MediaQuery.paddingOf(context).top + kToolbarHeight + 100.h;

  @override
  Widget build(BuildContext context) {
    final solid = solidHeight(context);
    final fade = 110.h;
    final veil = AppRole.shadow(strength);
    return IgnorePointer(
      child: SizedBox(
        width: double.infinity,
        height: solid + fade,
        child: DecoratedBox(
          decoration: BoxDecoration(
            gradient: LinearGradient(
              begin: Alignment.topCenter,
              end: Alignment.bottomCenter,
              colors: [veil, veil, AppRole.shadow(0)],
              stops: [0, solid / (solid + fade), 1],
            ),
          ),
        ),
      ),
    );
  }
}
