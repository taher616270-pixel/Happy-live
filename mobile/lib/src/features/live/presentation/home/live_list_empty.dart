import 'package:general/src/components/utd_stream/start_live_port.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/live/live_strings.dart';

/// The panel of the list of broadcasts when nobody is on air, in the two looks that draw their own (`live.list`): `list` (a round
/// disc, a pill button) and `grid` (a bare icon, a gradient pill). Both offer to go live when this build can start a broadcast.
Widget liveListEmptyList(BuildContext context) => const _EmptyList();

Widget liveListEmptyGrid(BuildContext context) => const _EmptyGrid();

class _EmptyList extends StatelessWidget {
  const _EmptyList();

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: context.paddingSymmetric(horizontal: AppSpace.xxl, vertical: AppSpace.hero),
      child: Column(
        children: [
          Container(
            padding: context.paddingAll(AppSpace.xl),
            decoration: BoxDecoration(shape: BoxShape.circle, color: AppRole.accent.withValues(alpha: 0.12)),
            child: Icon(Icons.podcasts, size: 56.sp, color: AppRole.accent),
          ),
          AppSpace.xl.hBox,
          TextWidget(
            LiveStrings.noLiveBroadcastsTitle.tr(),
            style: AppText.heading(context),
            textAlign: TextAlign.center,
          ),
          AppSpace.sm.hBox,
          TextWidget(
            LiveStrings.noLiveBroadcastsSubtitle.tr(),
            style: AppText.preview(context, color: AppRole.textPrimary.withValues(alpha: 0.7)),
            textAlign: TextAlign.center,
          ),
          AppSpace.xl.hBox,
          if (StartLivePort.available)
            AppButton.styled(
              onPressed: () => StartLivePort.start(context),
              title: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Icon(Icons.videocam_rounded, color: ColorManager.buttonTextColor, size: 20.sp),
                  AppSpace.sm.wBox,
                  TextWidget(
                    LiveStrings.goLiveNowLabel.tr(),
                    style: context.bodyMedium.w700.colorExt(ColorManager.buttonTextColor),
                  ),
                ],
              ),
              backgroundColor: AppRole.accent,
              width: 200.w,
              height: 46.h,
              radius: 23,
            ),
        ],
      ),
    );
  }
}

class _EmptyGrid extends StatelessWidget {
  const _EmptyGrid();

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsets.symmetric(horizontal: AppSpace.xxl.w, vertical: AppSpace.hero.h),
      child: Column(
        children: [
          Icon(Icons.podcasts, size: 56.sp, color: AppRole.accent),
          AppSpace.xl.hBox,
          Text(
            LiveStrings.noLiveBroadcastsTitle.tr(),
            style: AppText.heading(context),
            textAlign: TextAlign.center,
          ),
          AppSpace.sm.hBox,
          Text(
            LiveStrings.noLiveBroadcastsSubtitle.tr(),
            style: AppText.preview(context),
            textAlign: TextAlign.center,
          ),
          AppSpace.xl.hBox,
          const _GoLive(),
        ],
      ),
    );
  }
}

class _GoLive extends StatelessWidget {
  const _GoLive();

  @override
  Widget build(BuildContext context) {
    if (!StartLivePort.available) return const SizedBox.shrink();
    return GestureDetector(
      onTap: () => StartLivePort.start(context),
      child: Container(
        height: 46.h,
        width: 200.w,
        decoration: BoxDecoration(
          gradient: LinearGradient(
            colors: [AppRole.accent, AppRole.accent],
            begin: AlignmentDirectional.centerStart,
            end: AlignmentDirectional.centerEnd,
          ),
          borderRadius: BorderRadius.circular(AppRadius.full.r),
          boxShadow: [BoxShadow(color: AppRole.accent.withValues(alpha: 0.35), blurRadius: 16, offset: const Offset(0, 6))],
        ),
        child: Row(
          mainAxisAlignment: MainAxisAlignment.center,
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(Icons.videocam_rounded, color: ColorManager.buttonTextColor, size: 20.sp),
            AppSpace.sm.wBox,
            Text(
              LiveStrings.goLiveNowLabel.tr(),
              style: context.bodyMedium.w700.colorExt(ColorManager.buttonTextColor),
            ),
          ],
        ),
      ),
    );
  }
}
