part of '../setting_page.dart';

class EditNameIntroScreen extends StatefulWidget {
  final EnterRoomModel room;
  final String title;
  const EditNameIntroScreen(
      {super.key, required this.room, required this.title});

  @override
  State<EditNameIntroScreen> createState() => _EditNameIntroScreenState();
}

class _EditNameIntroScreenState extends State<EditNameIntroScreen> {
  TextEditingController roomNameController = TextEditingController();
  TextEditingController roomIntroController = TextEditingController();

  @override
  void initState() {
    roomNameController.text = widget.room.roomName ?? "";
    roomIntroController.text = widget.room.roomDescription ?? "";

    super.initState();
  }

  @override
  void dispose() {
    roomNameController.dispose();
    roomIntroController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return MediaQuery(
      data: MediaQueryData.fromView(View.of(context)),
      child: AppScaffold(
        backgroundColor: ColorManager.white,
        appBar: AppBarWidget(
          title: widget.title,
          actions: [
            AppButton.styled(
              title: StringManager.save.tr(),
              titleColor: ColorManager.black,
              width: 80.w,
              onPressed: () {
                if (!RoomTextFilter.allowsAll([roomNameController.text, roomIntroController.text])) return;
                di<UpdateRoomBloc>().add(
                  UpdateRoomEvent(
                    roomName: roomNameController.text,
                    ownerId: widget.room.ownerId.toString(),
                    roomDescription: roomIntroController.text,
                    roomVideoType: widget.room.streamType.toString(),
                    roomId: widget.room.id.toString(),
                  ),
                );
                Navigator.pop(context);
                Navigator.pop(context);
              },
              backgroundColor: ColorManager.transparent,
              height: 45.h,
            ),
          ],
        ),
        body: Column(
          children: [
            Padding(
              padding: context.paddingSymmetric(horizontal: 20, vertical: 30),
              child: AppTextField.styled(
                widget.title,
                cursorColor: PinnedColors.textPrimary,
                controller: widget.title == RoomStrings.roomName.tr()
                    ? roomNameController
                    : roomIntroController,
                fillColor: Colors.grey.withValues(alpha: (0.16)),
                minLines: 7,
                maxLines: 8,
                maxLength: 40,
                textColor: ColorManager.black,
                hintStyle: context.bodyMedium.bold
                    .colorExt(ColorManager.greyTextColor),
                enabledBorder: OutlineInputBorder(
                  borderRadius: 6.radius,
                  borderSide: const BorderSide(
                    color: ColorManager.transparent,
                    width: 1,
                  ),
                ),
                focusedBorder: OutlineInputBorder(
                  borderRadius: 6.radius,
                  borderSide: const BorderSide(
                    color: ColorManager.transparent,
                    width: 1,
                  ),
                ),
                border: OutlineInputBorder(
                  borderRadius: 6.radius,
                  borderSide: const BorderSide(
                    color: ColorManager.transparent,
                    width: 1,
                  ),
                ),
              ),
            ),
            const Spacer(),
            // Padding(
            //   padding: context.paddingSymmetric(horizontal: 20),
            //   child: AppButton.styled(
            //     title: StringManager.save.tr(),
            //     onPressed: () {
            //       di<UpdateRoomBloc>().add(
            //         UpdateRoomEvent(
            //           roomName: roomNameController.text,
            //           ownerId: widget.room.ownerId.toString(),
            //           roomDescription: roomIntroController.text,
            //         ),
            //       );
            //       Navigator.pop(context);
            //     },
            //     height: 45.h,
            //   ),
            // ),
            AppSpace.xxxl.hBox,
          ],
        ),
      ),
    );
  }
}
