import 'package:general/src/features/room/home_looks/home_looks_names.dart';
import 'package:general/src/features/room/domain/entities/room_entity.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/components/utd_stream/start_live_port.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/room_card_looks.dart';

/// zujaji (NEXO)'s look of a list tab of the home (today the Live tab's): the tab's body at 16pt side
/// padding, with the NEXO card and empty state. [tabId] is the tab the home hands in; it defaults to the one this look was made for.
class ChipFiltersLivesBody extends StatelessWidget {
  const ChipFiltersLivesBody({super.key, this.tabId = 'live'});

  final String tabId;

  @override
  Widget build(BuildContext context) =>
      homeTabBody(tabId, context, _args) ?? const SizedBox.shrink();

  static final HomeTabBodyArgs _args = HomeTabBodyArgs(
        horizontalPadding: 16,
        buildCard: (room, index, onTap) => RoomsCard(
          key: ValueKey('zujaji_live_${RoomEntity.ofItem(room).id}'),
          roomEntity: RoomEntity.ofItem(room),
          onTap: onTap,
          rank: index + 1,
        ),
        emptyState: (context) => Padding(
          padding: EdgeInsets.symmetric(horizontal: AppSpace.xxl.w, vertical: HomeLooksSpace.sixty.h),
          child: Column(
            children: [
              Icon(Icons.podcasts,
                  size: 56.sp, color: ColorManager.primary),
              18.hBox,
              Text(
                HomeLooksStrings.noLiveBroadcastsTitle.tr(),
                style: TextStyle(
                  color: ColorManager.textPrimary,
                  fontWeight: FontWeight.w700,
                  fontSize: 17.sp,
                ),
                textAlign: TextAlign.center,
              ),
              8.hBox,
              Text(
                HomeLooksStrings.noLiveBroadcastsSubtitle.tr(),
                style: TextStyle(
                  color: ColorManager.secondaryText,
                  fontSize: 13.sp,
                ),
                textAlign: TextAlign.center,
              ),
              22.hBox,
              const _GoLiveCta(),
            ],
          ),
        ),
      );
}

/// "Go live now" call-to-action for the empty lives list. Behaviour is the
/// same as [HeaderTabsLivesBody]'s CTA (owner spec 2026-06-11) — which Zujaji was
/// missing, leaving its empty state a dead end — rendered in the Zujaji
/// gradient-pill idiom instead of Asri's [AppButton.styled].
class _GoLiveCta extends StatelessWidget {
  const _GoLiveCta();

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
            colors: HomeLooksColors.ctaRamp(),
            begin: AlignmentDirectional.centerStart,
            end: AlignmentDirectional.centerEnd,
          ),
          borderRadius: BorderRadius.circular(HomeLooksRadius.twentyThree.r),
          boxShadow: [
            BoxShadow(
              color: ColorManager.primary.withValues(alpha: 0.35),
              blurRadius: 16,
              offset: const Offset(0, 6),
            ),
          ],
        ),
        child: Row(
          mainAxisAlignment: MainAxisAlignment.center,
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(Icons.videocam_rounded,
                color: ColorManager.white, size: 20.sp),
            8.wBox,
            Text(
              HomeLooksStrings.goLiveNowLabel.tr(),
              style: TextStyle(
                color: ColorManager.white,
                fontWeight: FontWeight.w700,
                fontSize: 14.sp,
              ),
            ),
          ],
        ),
      ),
    );
  }
}
