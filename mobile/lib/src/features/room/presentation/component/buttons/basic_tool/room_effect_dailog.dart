import 'package:general/src/components/utd_stream/room_user_fields.dart';
import 'package:general/src/features/room/room_strings.dart';
import 'package:flutter/cupertino.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/components/utd_stream/close_effect_entity.dart';
import 'package:general/src/features/room/presentation/manager/clear_mode_manager/clear_mode_bloc.dart';
import 'package:general/src/features/room/presentation/manager/clear_mode_manager/clear_mode_event.dart';
import 'package:general/src/features/room/presentation/manager/clear_mode_manager/clear_mode_state.dart';

class RoomEffectDailog extends StatelessWidget {
  const RoomEffectDailog({super.key});

  @override
  Widget build(BuildContext context) {
    return Container(
      height: ScreenUtil().screenHeight * 0.45,
      width: ScreenUtil().screenWidth,
      decoration: BoxDecoration(
        color: PinnedColors.surface,
        borderRadius: BorderRadius.only(
          topLeft: Radius.circular(AppRadius.md.r),
          topRight: Radius.circular(AppRadius.md.r),
        ),
      ),
      child: BlocConsumer<ClearModeBloc, ClearModeState>(
        bloc: di<ClearModeBloc>(),
        listener: (context, state) {
          if (state is ClearModeSuccessState) {
            final roomEffects = MyDataModel.getInstance().roomEffects;
            if (roomEffects != null) {
              roomEffects.showAnnouncement = state.data.showAnnouncement;
              roomEffects.showGift = state.data.showGift;
              roomEffects.showEntring = state.data.showEntring;
            }
          }
        },
        builder: (context, state) {
          if (state is ClearModeSuccessState) {
            return roomEffectBody(context, state.data);
          }
          final roomEffects = MyDataModel.getInstance().roomEffects;
          if (roomEffects == null) {
            return const Center(child: AppLoading(color: PinnedColors.gold));
          }
          return roomEffectBody(context, roomEffects);
        },
      ),
    );
  }

  Widget roomEffectBody(BuildContext context, CloseEffectEntity data) {
    return SingleChildScrollView(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          AppSpace.sm.hBox,
          Padding(
            padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.h),
            child: Row(
              children: [
                Text(
                  RoomStrings.blockGift.tr(),
                  style: context.bodyMedium.w400.colorExt(
                    ColorManager.whiteColor,
                  ),
                ),
                const Spacer(),
                Transform.scale(
                  scaleY: 0.9,
                  child: AppSwitch(
                    value: data.showGift ?? false,
                    onChanged: (value) {
                      di<ClearModeBloc>()
                          .add(const ClearModeEvent(key: "show_git"));
                    },
                  ),
                ),
              ],
            ),
          ),
          AppSpace.xs.hBox,
          Container(
            width: ScreenUtil().screenWidth,
            color: PinnedColors.surface,
            padding:
                context.paddingOnly(start: 15, end: 15, top: 10, bottom: 30),
            child: Text(
              RoomStrings.giftEffect.tr(),
              style: context.bodySmall.size(10).colorExt(
                    ColorManager.whiteColor.withValues(
                      alpha: (0.6),
                    ),
                  ),
            ),
          ),
          AppSpace.xs.hBox,
          Padding(
            padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.h),
            child: Row(
              children: [
                Text(
                  RoomStrings.entries.tr(),
                  style: context.bodyMedium.w400.colorExt(
                    ColorManager.whiteColor,
                  ),
                ),
                const Spacer(),
                Transform.scale(
                  scaleY: 0.9,
                  child: AppSwitch(
                    value: data.showEntring ?? false,
                    onChanged: (value) {
                      di<ClearModeBloc>().add(
                        const ClearModeEvent(key: "show_entrance"),
                      );
                    },
                  ),
                ),
              ],
            ),
          ),
          AppSpace.xs.hBox,
          Container(
            width: ScreenUtil().screenWidth,
            color: PinnedColors.surface,
            padding: context.paddingOnly(
              start: 15,
              end: 15,
              top: 10,
              bottom: 30,
            ),
            child: Text(
              RoomStrings.entriesEffect.tr(),
              style: context.bodySmall.size(10).colorExt(
                    ColorManager.whiteColor.withValues(alpha: (0.6)),
                  ),
            ),
          ),
          AppSpace.xs.hBox,
          Padding(
            padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.h),
            child: Row(
              children: [
                Text(
                  RoomStrings.banners.tr(),
                  style: context.bodyMedium.w400.colorExt(
                    ColorManager.whiteColor,
                  ),
                ),
                const Spacer(),
                Transform.scale(
                  scaleY: 0.9,
                  child: AppSwitch(
                    value: data.showAnnouncement ?? false,
                    onChanged: (value) {
                      di<ClearModeBloc>().add(
                        const ClearModeEvent(key: "show_announcement"),
                      );
                    },
                  ),
                ),
              ],
            ),
          ),
          AppSpace.xs.hBox,
          Container(
            width: ScreenUtil().screenWidth,
            color: PinnedColors.surface,
            padding: context.paddingOnly(
              start: 15,
              end: 15,
              top: 10,
              bottom: 30,
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  RoomStrings.bannersEffect.tr(),
                  style: context.bodySmall.size(10).colorExt(
                        ColorManager.white.withValues(alpha: (0.6)),
                      ),
                ),
                AppSpace.xs.hBox,
                Text(
                  RoomStrings.bannersEffectAlert.tr(),
                  style: context.bodySmall
                      .size(10)
                      .colorExt(ColorManager.redIndicator),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
