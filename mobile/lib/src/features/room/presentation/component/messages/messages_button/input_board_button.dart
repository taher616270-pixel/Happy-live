import 'package:general/src/features/room/room_controls_looks.dart';
import 'package:general/src/features/room/room_stage_looks.dart';
import 'package:general/src/features/room/room_strings.dart';
import 'package:general/src/features/room/room_assets.dart';
import 'package:general/src/features/room/presentation/component/messages/messages_button/audio_input_board.dart';
import 'package:general/src/core/index.dart';

/// @nodoc
class AudioRoomInRoomMessageInputBoardButton extends StatefulWidget {
  final bool rootNavigator;
  final Function(int)? onSheetPopUp;
  final Function(int)? onSheetPop;

  const AudioRoomInRoomMessageInputBoardButton({
    super.key,
    this.rootNavigator = false,
    this.onSheetPopUp,
    this.onSheetPop,
  });

  @override
  State<AudioRoomInRoomMessageInputBoardButton> createState() =>
      _AudioRoomInRoomMessageInputBoardButtonState();
}

/// @nodoc
class _AudioRoomInRoomMessageInputBoardButtonState
    extends State<AudioRoomInRoomMessageInputBoardButton> {
  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: () {
        final key = DateTime.now().millisecondsSinceEpoch;
        widget.onSheetPopUp?.call(key);

        Navigator.of(
          context,
          rootNavigator: widget.rootNavigator,
        )
            .push(
          AudioInRoomMessageInputBoard(
            rootNavigator: widget.rootNavigator,
          ),
        )
            .then((value) {
          widget.onSheetPop?.call(key);
        });
      },
      child: roomBottomBarStyle != null
          ? _OutlinedField(style: roomBottomBarStyle!)
          : roomPictureIcons
          ? Image.asset(
              RoomAssets.chatIcon,
              width: 36.w,
              height: 36.h,
              fit: BoxFit.cover,
            )
          : Container(
              padding: context.paddingOnly(start: 5),
              decoration: BoxDecoration(
                color: ColorManager.white.withValues(alpha: 0.2),
                borderRadius: 20.radius,
              ),
              width: ScreenUtil().screenWidth * 0.3,
              height: 30,
              child: Row(
                children: [
                  AppSpace.lg.wBox,
                  // the field is a share of the screen: a long word (a language, a large font) ends in an ellipsis inside it
                  Flexible(
                    child: TextWidget(
                      RoomStrings.sendMessage.tr(),
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: context.bodySmall.colorExt(ColorManager.white),
                    ),
                  ),
                ],
              ),
            ),
    );
  }
}

/// The writing field of a bottom bar look: a capsule with a line and no fill, the hint in the look's muted ink.
class _OutlinedField extends StatelessWidget {
  const _OutlinedField({required this.style});

  final RoomBottomBarStyle style;

  @override
  Widget build(BuildContext context) {
    return Container(
      key: const ValueKey('room_input_field'),
      width: style.fieldWidth.w,
      height: style.fieldHeight.h,
      padding: EdgeInsetsDirectional.only(start: AppSpace.lg.w, end: AppSpace.md.w),
      alignment: AlignmentDirectional.centerStart,
      decoration: BoxDecoration(
        color: style.fieldFill?.call(),
        borderRadius: BorderRadius.circular(style.fieldHeight),
        border: style.fieldBorder == null ? null : Border.all(color: style.fieldBorder!(), width: 1),
      ),
      child: TextWidget(RoomStrings.sendMessage.tr(), style: context.bodySmall.colorExt(style.fieldInk())),
    );
  }
}
