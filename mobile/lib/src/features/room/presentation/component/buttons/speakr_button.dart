import 'package:general/src/features/room/room_controls_looks.dart';
import 'package:general/src/features/room/room_strings.dart';
import 'package:general/src/features/room/room_assets.dart';
import 'package:general/src/features/room/presentation/room_controller.dart';
import '../../../../../core/index.dart';

class SpeakerButton extends StatelessWidget {
  const SpeakerButton({super.key});

  @override
  Widget build(BuildContext context) {
    final controller = RoomData.instance.utdController;
    if (controller == null) return const SizedBox();

    return ValueListenableBuilder<bool>(
      valueListenable: controller.mediaController.isAllRemoteAudioMuted,
      builder: (context, isMuted, _) {
        return GestureDetector(
          onTap: () {
            controller.mediaController.muteAllRemoteAudio(!isMuted);
          },
          child: roomPictureIcons
              ? Image.asset(
                  isMuted
                      ? RoomAssets.soundOffIcon
                      : RoomAssets.soundOnIcon,
                  width: 36.w,
                  height: 36.h,
                  fit: BoxFit.cover,
                )
              : Container(
                  padding: context.paddingAll(5),
                  margin: context.paddingOnly(top: 5),
                  width: 90.w,
                  child: Column(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      Container(
                        padding: context.paddingAll(9),
                        decoration: BoxDecoration(
                            color: PinnedColors.sheetIconBg,
                            borderRadius: 30.radius),
                        child: Image.asset(
                          isMuted
                              ? RoomAssets.volumeOff
                              : RoomAssets.volume,
                          width: 30.w,
                          height: 30.h,
                          color: PinnedColors.sheetIcon,
                        ),
                      ),
                      AppSpace.xs.hBox,
                      Text(
                        isMuted
                            ? RoomStrings.turnOnSound.tr()
                            : RoomStrings.turnOffSound.tr(),
                        style: context.bodySmall
                            .colorExt(PinnedColors.sheetIcon)
                            .copyWith(fontSize: AppText.minSize.sp),
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                      ),
                    ],
                  ),
                ),
        );
      },
    );
  }
}
