import 'package:general/src/features/room/room_strings.dart';
import 'package:general/src/features/room/room_assets.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/room.dart';

class LockRoomDialog extends StatefulWidget {
  const LockRoomDialog({super.key});

  static bool roomIsLoked = false;

  @override
  State<LockRoomDialog> createState() => _LockRoomDialogState();
}

class _LockRoomDialogState extends State<LockRoomDialog> {
  final int _passwordLength = 6;
  TextEditingController passwordcontroler = TextEditingController();

  @override
  void dispose() {
    passwordcontroler.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: context.paddingOnly(top: 20, start: 10, end: 10),
      decoration: BoxDecoration(
        color: ColorManager.white,
        borderRadius: BorderRadius.only(
          topLeft: 20.radiusCircular,
          topRight: 20.radiusCircular,
        ),
      ),
      child: Padding(
        padding: EdgeInsets.only(
          bottom: MediaQuery.of(context).viewInsets.bottom,
        ),
        child: SingleChildScrollView(
          // Wrap entire content
          child: Padding(
            padding: context.paddingAll(20),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.center,
              children: [
                Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      RoomStrings.lockRoomDialog.tr(),
                      style: context.bodyMedium
                          .size(16)
                          .colorExt(PinnedColors.textPrimary)
                          .bold,
                    ),
                    AppSpace.md.hBox,
                    AppDivider(color: ColorManager.grey.withValues(alpha: 0.1)),
                    AppSpace.xl.hBox,
                  ],
                ),
                Image.asset(
                  RoomAssets.lockIcon,
                  filterQuality: FilterQuality.high,
                  color: PinnedColors.gold,
                  colorBlendMode: BlendMode.modulate,
                  scale: 4,
                ),
                AppSpace.xl.hBox,
                Text(
                  RoomStrings.enterSecretNumber.tr(),
                  style: context.bodyMedium
                      .size(14)
                      .colorExt(PinnedColors.textPrimary.withValues(alpha: 0.5)),
                ),
                AppSpace.xl.hBox,
                AppTextField.pin(controller: passwordcontroler, length: _passwordLength, autofocus: true, onChanged: (_) => setState(() {})),
                AppSpace.xxxl.hBox,
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    Expanded(
                      child: AppButton.styled(
                        title: StringManager.cancel.tr(),
                        height: 50.h,
                        fontSize: AppText.title(context).fontSize!,
                        titleColor: ColorManager.blackColor,
                        fontWeight: FontWeight.w400,
                        borderColor: ColorManager.grey,
                        padding: context.paddingSymmetric(horizontal: 15),
                        backgroundColor: ColorManager.transparent,
                        onPressed: () {
                          Navigator.pop(context);
                        },
                      ),
                    ),
                    Expanded(
                      child: InkWell(
                        onDoubleTap: () {},
                        child: AppButton.styled(
                          title: StringManager.confirm.tr(),
                          height: 50.h,
                          padding: context.paddingSymmetric(horizontal: 15),
                          fontSize: AppText.title(context).fontSize!,
                          titleColor: ColorManager.whiteColor,
                          backgroundColor: PinnedColors.gold,
                          fontWeight: FontWeight.w400,
                          onPressed: () {
                            if (passwordcontroler.text.length !=
                                _passwordLength) {
                              AppToast.error(context, RoomStrings.passwordShouldBe6.tr());
                            } else {
                              di<UpdateRoomBloc>().add(
                                UpdateRoomEvent(
                                  roomPass: passwordcontroler.text,
                                  roomVideoType: RoomData.instance.room.streamType
                                      .toString(),
                                  ownerId:
                                      MyDataModel.getInstance().id.toString(),
                                  roomId: RoomData.instance.room.id.toString(),
                                ),
                              );
                              LockRoomDialog.roomIsLoked = true;
                              // Real-time lock badge: flip locally + broadcast to
                              // everyone in the room.
                              RoomData.instance.isRoomLocked.value = true;
                              sendRoomData(data: {
                                "messageContent": {
                                  "message": "roomPassword",
                                  "value": true,
                                }
                              });
                              Navigator.pop(context);
                            }
                          },
                        ),
                      ),
                    ),
                  ],
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
