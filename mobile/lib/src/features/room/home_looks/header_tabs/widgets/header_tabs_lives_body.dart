import 'package:general/src/features/room/home_looks/home_looks_names.dart';
import 'package:general/src/features/room/domain/entities/room_entity.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/components/utd_stream/start_live_port.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/room_card_looks.dart';

/// asri's look of a list tab of the home (today the Live tab's): the tab's body at 10pt side padding, with asri's card and its "be the first to
/// go live" empty state. [tabId] is the tab the home hands in; it defaults to the one this look was made for.
class HeaderTabsLivesBody extends StatelessWidget {
  const HeaderTabsLivesBody({super.key, this.tabId = 'live'});

  final String tabId;

  @override
  Widget build(BuildContext context) =>
      homeTabBody(
        tabId,
        context,
        HomeTabBodyArgs(
          horizontalPadding: 10,
          buildCard: (room, index, onTap) => RoomsCard(
            key: ValueKey('asri_${RoomEntity.ofItem(room).id}'),
            roomEntity: RoomEntity.ofItem(room),
            onTap: onTap,
            rank: index + 1,
          ),
          emptyState: (context) => const _NoLivesNow(),
        ),
      ) ??
      const SizedBox.shrink();
}

/// Pretty empty state for the lives list: no one is live right now — be the
/// first to go live and invite your friends. CTA opens the go-live flow.
class _NoLivesNow extends StatelessWidget {
  const _NoLivesNow();

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: context.paddingSymmetric(horizontal: 24, vertical: 60),
      child: Column(
        children: [
          Container(
            padding: context.paddingAll(22),
            decoration: BoxDecoration(
              shape: BoxShape.circle,
              color: ColorManager.primary.withValues(alpha: 0.12),
            ),
            child: Icon(Icons.podcasts,
                size: 56.sp, color: ColorManager.primary),
          ),
          18.hBox,
          TextWidget(
            HomeLooksStrings.noLiveBroadcastsTitle.tr(),
            style: context.bodyLarge.w700
                .colorExt(ColorManager.textPrimary)
                .size(17),
            textAlign: TextAlign.center,
          ),
          AppSpace.sm.hBox,
          TextWidget(
            HomeLooksStrings.noLiveBroadcastsSubtitle.tr(),
            style: context.bodyMedium
                .colorExt(ColorManager.textPrimary.withValues(alpha: 0.7)),
            textAlign: TextAlign.center,
          ),
          22.hBox,
          if (StartLivePort.available)
            AppButton.styled(
              onPressed: () => StartLivePort.start(context),
              title: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Icon(Icons.videocam_rounded,
                      color: ColorManager.buttonTextColor, size: 20.sp),
                  AppSpace.sm.wBox,
                  TextWidget(
                    HomeLooksStrings.goLiveNowLabel.tr(),
                    style: context.bodyMedium.w700
                        .colorExt(ColorManager.buttonTextColor),
                  ),
                ],
              ),
              backgroundColor: ColorManager.primary,
              width: 200.w,
              height: 46.h,
              radius: 23,
            ),
        ],
      ),
    );
  }
}
