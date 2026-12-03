import 'package:general/src/core/index.dart';

/// Whether the person has a status (a story) and whether I have seen it.
enum AppRingState { none, unseen, seen }

/// Sizes of the status ring, kit units scaled with `.w`. Every user of [AppAvatarRing] takes them; none sets its own.
abstract final class AppRing {
  /// Line of a new status: thick and in the accent.
  static const double stroke = 4;

  /// Line of a seen status: thinner and grey, inside the same box so the row does not move.
  static const double seenStroke = 2;

  /// Empty space (the page colour shows through) between the line and the picture.
  static const double gap = 3;

  /// The slim ring of the status page (like the reference): a 2 line and a 2 gap, new and seen alike (the colour says which).
  static const double slimStroke = 2;
  static const double slimGap = 2;
}

/// A ring around a picture for someone with a status, like WhatsApp: a thick accent line when it is new, a thinner clear grey
/// line when seen, and nothing (the same space, so rows do not jump) when there is none. A gap shows the page colour between the
/// line and the picture. [child] is the picture at its own size (a circle); the sizes are [AppRing].
class AppAvatarRing extends StatelessWidget {
  const AppAvatarRing({super.key, required this.child, required this.state, this.slim = false});

  final Widget child;
  final AppRingState state;

  /// The thin ring of the status page ([AppRing.slimStroke]); false: the kit ring (4 new, 2 seen).
  final bool slim;

  /// Grey of a seen status: the secondary ink eased toward the surface, so it reads on both palettes and never looks like the accent.
  static Color get seenColor => Color.alphaBlend(AppRole.textSecondary.withValues(alpha: 0.7), AppRole.surface);

  /// The ring colour of [state]; null when there is none.
  static Color? colorOf(AppRingState state) => switch (state) {
    AppRingState.unseen => AppRole.accentEdge,
    AppRingState.seen => seenColor,
    AppRingState.none => null,
  };

  @override
  Widget build(BuildContext context) {
    final Color? c = colorOf(state);
    final double line = slim ? AppRing.slimStroke : (state == AppRingState.seen ? AppRing.seenStroke : AppRing.stroke);
    // The line is painted inside this space, so the space is the line and the gap.
    final double space = slim ? (AppRing.slimStroke + AppRing.slimGap).w : (AppRing.stroke + AppRing.gap).w;
    return DecoratedBox(
      key: const ValueKey('avatar_ring'),
      decoration: BoxDecoration(shape: BoxShape.circle, border: Border.all(color: c ?? ColorManager.transparent, width: line.w)),
      child: Padding(
        padding: EdgeInsets.all(space),
        child: ClipOval(child: child),
      ),
    );
  }
}

/// The picture of someone whose status is text: a disc in the accent with the first letter of the text, scaled to the disc and never
/// under [AppText.minSize]. The whole text does not fit a round picture; the status viewer shows it. Give it to [AppAvatarRing.child].
class AppStatusTextDisc extends StatelessWidget {
  const AppStatusTextDisc({super.key, required this.text, required this.size});

  final String text;

  /// Width and height, in logical pixels (not scaled here).
  final double size;

  @override
  Widget build(BuildContext context) {
    final String first = text.trim().isEmpty ? '' : text.trim().characters.first;
    return Container(
      key: const ValueKey('status_text_disc'),
      width: size,
      height: size,
      alignment: Alignment.center,
      decoration: BoxDecoration(shape: BoxShape.circle, color: AppRole.accent),
      child: Text(
        first,
        maxLines: 1,
        style: context.bodyMedium.w700.colorExt(AppRole.onAccent).copyWith(fontSize: size * 0.45 < AppText.minSize ? AppText.minSize : size * 0.45, height: 1),
      ),
    );
  }
}
