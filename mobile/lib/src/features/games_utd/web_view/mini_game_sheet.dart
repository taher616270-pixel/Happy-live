import 'package:general/src/core/index.dart';

/// Mini game mode: a game opened over another screen plays in a bottom sheet, so the screen above it stays in sight
/// and keeps going. The sheet has no title and no close button: the game's own back button (closeGame) and the back
/// key close it, and the error screen of a game that did not load has a close button.
class MiniGameSheet extends StatelessWidget {
  const MiniGameSheet({super.key, required this.child});

  /// The game (the provider's web view).
  final Widget child;

  /// The least and the largest share of the screen the sheet takes.
  static const double minShare = 0.60;
  static const double maxShare = 0.65;

  /// The provider's mini layout is 750 x 1044: the sheet takes that shape when it fits between the two shares, else
  /// the nearest share.
  static double heightFor(Size screen) =>
      (screen.width * 1044 / 750).clamp(screen.height * minShare, screen.height * maxShare);

  @override
  Widget build(BuildContext context) {
    return Container(
      height: heightFor(MediaQuery.sizeOf(context)),
      clipBehavior: Clip.antiAlias,
      decoration: BoxDecoration(
        color: AppRole.surface,
        borderRadius: BorderRadius.vertical(top: Radius.circular(AppRadius.sheet.r)),
      ),
      child: SafeArea(top: false, child: child),
    );
  }
}
