import 'package:general/src/core/index.dart';

/// Room-level badge with ONE failure rule for every theme:
///
///   a level image that fails to download behaves exactly like a room that
///   has no level image at all — it NEVER leaves a broken-image frame pinned
///   to the corner of the card.
///
/// What "no level image" looks like stays a theme decision and is passed in as
/// [fallback]: the default/Naqi/Asri cards render nothing, Zujaji renders
/// its default first-level pill. That keeps every card's existing empty state
/// intact while removing the pinned error frame the default card and Naqi
/// used to show.
class RoomLevelBadge extends StatefulWidget {
  final String? levelImage;
  final double width;
  final double height;
  final BoxFit boxFit;

  /// Painted when there is no level image, or when the image failed.
  final Widget? fallback;

  const RoomLevelBadge({
    super.key,
    required this.levelImage,
    this.width = 30,
    this.height = 30,
    this.boxFit = BoxFit.cover,
    this.fallback,
  });

  @override
  State<RoomLevelBadge> createState() => _RoomLevelBadgeState();
}

class _RoomLevelBadgeState extends State<RoomLevelBadge> {
  bool _failed = false;

  @override
  void didUpdateWidget(covariant RoomLevelBadge oldWidget) {
    super.didUpdateWidget(oldWidget);
    // Card recycled for another room: give the new url a fresh attempt.
    if (oldWidget.levelImage != widget.levelImage) _failed = false;
  }

  @override
  Widget build(BuildContext context) {
    final url = widget.levelImage ?? '';
    if (url.isEmpty || _failed) {
      return widget.fallback ?? const SizedBox.shrink();
    }
    return ImageViewWidget(
      url: url,
      boxFit: widget.boxFit,
      width: widget.width,
      height: widget.height,
      // oneShot collapses the error frame to nothing while detectError swaps
      // this subtree out on the next frame.
      isStopLoadingAndError: false,
      oneShot: true,
      detectError: () {
        if (mounted) setState(() => _failed = true);
      },
    );
  }
}
