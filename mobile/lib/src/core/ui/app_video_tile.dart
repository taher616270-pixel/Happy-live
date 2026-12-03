import 'package:general/src/core/index.dart';

/// A video card: a picture (or a placeholder when there is none), the duration pill and a
/// round play button. It plays nothing: [onPlay] is the caller's.
class AppVideoTile extends StatelessWidget {
  const AppVideoTile({
    super.key,
    this.thumbnail,
    this.duration,
    this.onPlay,
    this.aspectRatio = 16 / 9,
    this.semanticLabel,
  });

  final Widget? thumbnail;
  final Duration? duration;
  final VoidCallback? onPlay;
  final double aspectRatio;
  final String? semanticLabel;

  static String format(Duration d) {
    final m = d.inMinutes.remainder(60).toString().padLeft(d.inHours > 0 ? 2 : 1, '0');
    final s = d.inSeconds.remainder(60).toString().padLeft(2, '0');
    return d.inHours > 0 ? '${d.inHours}:$m:$s' : '$m:$s';
  }

  @override
  Widget build(BuildContext context) {
    final radius = BorderRadius.circular(AppRadius.lg.r);
    final Duration? len = duration;
    return Semantics(
      button: onPlay != null,
      label: semanticLabel,
      excludeSemantics: semanticLabel != null,
      onTap: onPlay,
      child: ClipRRect(
        borderRadius: radius,
        child: AspectRatio(
          aspectRatio: aspectRatio,
          child: InkWell(
            onTap: onPlay,
            child: Stack(
              fit: StackFit.expand,
              children: [
                thumbnail ??
                    ColoredBox(
                      key: const ValueKey('video_tile_placeholder'),
                      color: AppRole.surfaceSunken,
                      child: const Center(
                        child: AppIcon(Icons.videocam_rounded, tone: AppIconTone.secondary),
                      ),
                    ),
                Center(
                  child: Container(
                    width: AppSize.avatarSm.h,
                    height: AppSize.avatarSm.h,
                    decoration: BoxDecoration(color: AppRole.coverGlass, shape: BoxShape.circle),
                    child: Icon(Icons.play_arrow_rounded, size: AppSize.icon.h, color: AppRole.onDark),
                  ),
                ),
                if (len != null)
                  PositionedDirectional(
                    end: AppSpace.sm.w,
                    bottom: AppSpace.sm.h,
                    child: Container(
                      padding: EdgeInsets.symmetric(horizontal: AppSpace.sm.w, vertical: AppSpace.xs.h),
                      decoration: BoxDecoration(
                        color: AppRole.coverGlass,
                        borderRadius: BorderRadius.circular(AppRadius.full.r),
                      ),
                      child: Text(format(len), style: context.bodySmall.w600.colorExt(AppRole.onDark)),
                    ),
                  ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
