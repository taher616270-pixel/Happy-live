import 'package:general/src/core/index.dart';
import 'package:shimmer/shimmer.dart';

/// A shimmering placeholder block shown while content loads; give it the size
/// of the thing it stands in for. [AppSkeleton.circle] is an avatar: its width and its height are scaled with the same factor (`.r`),
/// where a block scales its width by the screen's width and its height by the screen's height, so it stays round on a screen that is not
/// the design's proportions (on a 360 x 640 phone `.w` and `.h` made a 40 dp circle 38.4 x 31.5).
///
/// The block is the text ink at 12% over whatever it sits on (a card, the page, a sheet), so it reads on every surface in every
/// look: a fixed surface colour was 1.04:1 against the dark card. The band that sweeps over it is one step lighter, never the surface.
///
/// [onPicture] is for a block over a picture or a stage that is dark in both looks (a ranking's podium): there the text ink is dark in the light look and
/// the block vanished, so it is [AppRole.fixedDarkText] at 18% with a band of 30%, whatever the look.
class AppSkeleton extends StatelessWidget {
  const AppSkeleton({
    super.key,
    this.width,
    this.height = 16,
    this.radius = AppRadius.sm,
    this.onPicture = false,
  }) : _round = false, _byWidth = false;

  /// A block that keeps its proportion: width and height are scaled with the same factor (`.w`), like [AppStatusCard] of the status page.
  const AppSkeleton.card({super.key, required double this.width, required this.height, this.radius = AppRadius.sm, this.onPicture = false}) : _round = false, _byWidth = true;

  const AppSkeleton.circle({super.key, double size = 40, this.onPicture = false})
    : width = size,
      height = size,
      radius = AppRadius.full,
      _round = true,
      _byWidth = false;

  final double? width;
  final double height;
  final double radius;
  final bool onPicture;
  final bool _round;
  final bool _byWidth;

  /// The feed post while it loads: a card with a picture-sized block under a header and two lines (same card and spacing as [AppFeedPostCard]).
  static Widget post({Key? key}) => _SkeletonPost(key: key);

  /// A horizontal strip of trending cards while it loads: a heading block over [count] blocks of [AppTrendCard]'s size.
  static Widget trendStrip({Key? key, int count = 4}) => _SkeletonTrend(key: key, count: count);

  /// A horizontal strip of statuses while it loads: [count] blocks of [AppStatusCard]'s size; with [ownerRing] the size of the status page's card.
  static Widget statusStrip({Key? key, int count = 5, bool ownerRing = false}) => _SkeletonStatus(key: key, count: count, ownerRing: ownerRing);

  static const double _restAlpha = 0.12;

  // The dark look's ink is the lighter of the two, so the band adds ink; the light look's is the darker, so the band takes some away.
  static const double _bandAlphaDark = 0.18;
  static const double _bandAlphaLight = 0.05;
  static const double _pictureRestAlpha = 0.18;
  static const double _pictureBandAlpha = 0.30;

  @override
  Widget build(BuildContext context) {
    final ink = onPicture ? AppRole.fixedDarkText : AppRole.textPrimary;
    return Shimmer.fromColors(
      baseColor: ink.withValues(alpha: onPicture ? _pictureRestAlpha : _restAlpha),
      highlightColor: ink.withValues(alpha: onPicture ? _pictureBandAlpha : AppThemeMode.isDark ? _bandAlphaDark : _bandAlphaLight),
      // Only the shape: the shimmer paints this box in its own colours. Where the box starts part-way into a pixel the shimmer's rectangle does not
      // reach that pixel, and the box's own colour stays on it at the share it covers; so it is a colour of the surface, a shade of the card, and
      // not the ink (which was a dark hairline along the top of a block and a few dots on a circle).
      child: Container(
        width: _round ? width?.r : width?.w,
        height: _round ? height.r : (_byWidth ? height.w : height.h),
        decoration: BoxDecoration(
          color: onPicture ? AppRole.fixedDarkBg : AppRole.surfaceSunken,
          borderRadius: BorderRadius.circular(radius.r),
        ),
      ),
    );
  }
}

class _SkeletonPost extends StatelessWidget {
  const _SkeletonPost({super.key});

  @override
  Widget build(BuildContext context) {
    final double side = AppSpace.md.w;
    return Container(
      key: const ValueKey('skeleton_post'),
      decoration: BoxDecoration(
        color: AppRole.surface,
        borderRadius: BorderRadius.circular(AppRadius.lg.r + 2.r),
        border: Border.all(color: AppRole.border),
      ),
      padding: EdgeInsets.fromLTRB(side, AppSpace.md.h, side, AppSpace.md.h),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        mainAxisSize: MainAxisSize.min,
        children: [
          Row(children: [
            const AppSkeleton.circle(size: AppSize.avatarSm),
            AppSpace.sm.wBox,
            const Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              AppSkeleton(width: 110, height: 12),
              SizedBox(height: 6),
              AppSkeleton(width: 64, height: 9),
            ]),
          ]),
          AppSpace.md.hBox,
          const FractionallySizedBox(widthFactor: 0.9, child: AppSkeleton(height: 12)),
          AppSpace.sm.hBox,
          const FractionallySizedBox(widthFactor: 0.6, child: AppSkeleton(height: 12)),
          AppSpace.md.hBox,
          const AppSkeleton(width: double.infinity, height: 200, radius: AppRadius.lg),
          AppSpace.md.hBox,
          const AppSkeleton(width: 150, height: 14),
        ],
      ),
    );
  }
}

class _SkeletonTrend extends StatelessWidget {
  const _SkeletonTrend({super.key, required this.count});

  final int count;

  @override
  Widget build(BuildContext context) {
    return Column(
      key: const ValueKey('skeleton_trend'),
      crossAxisAlignment: CrossAxisAlignment.start,
      mainAxisSize: MainAxisSize.min,
      children: [
        Padding(
          padding: EdgeInsetsDirectional.only(start: AppSpace.md.w + 2.w, bottom: AppSpace.sm.h),
          child: const AppSkeleton(width: 100, height: 16),
        ),
        SizedBox(
          height: 150.h,
          child: ListView.separated(
            physics: const NeverScrollableScrollPhysics(),
            scrollDirection: Axis.horizontal,
            padding: EdgeInsets.symmetric(horizontal: AppSpace.md.w),
            itemCount: count,
            separatorBuilder: (_, __) => AppSpace.sm.wBox,
            itemBuilder: (_, __) => const AppSkeleton(width: 112, height: 150, radius: AppRadius.md),
          ),
        ),
      ],
    );
  }
}

class _SkeletonStatus extends StatelessWidget {
  const _SkeletonStatus({super.key, required this.count, required this.ownerRing});

  final int count;
  final bool ownerRing;

  @override
  Widget build(BuildContext context) {
    final double width = ownerRing ? AppStatusCard.ringWidth : AppStatusCard.width;
    final double height = ownerRing ? AppStatusCard.ringHeight : AppStatusCard.height;
    return SizedBox(
      key: const ValueKey('skeleton_status'),
      height: ownerRing ? height.w : height.h,
      child: ListView.separated(
        physics: const NeverScrollableScrollPhysics(),
        scrollDirection: Axis.horizontal,
        padding: EdgeInsets.symmetric(horizontal: AppSpace.md.w),
        itemCount: count,
        separatorBuilder: (_, __) => AppSpace.sm.wBox,
        itemBuilder: (_, __) => ownerRing
            ? AppSkeleton.card(width: width, height: height, radius: AppSpace.md)
            : AppSkeleton(width: width, height: height, radius: AppRadius.md),
      ),
    );
  }
}
