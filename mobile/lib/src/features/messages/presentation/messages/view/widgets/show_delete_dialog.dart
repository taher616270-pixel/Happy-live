import 'package:general/src/features/chats/chat_strings.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/messages/messages.dart';

void showDeleteDialog(
  BuildContext context, {
  required VoidCallback onDeleteForEveryone,
  required VoidCallback onDeleteForMe,
}) {
  AppDialog.open(
    context: context,
    builder: (context) {
      return Dialog(
        backgroundColor: ColorManager.surfaceCardColor,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(AppRadius.lg.r),
        ),
        child: Padding(
          padding: EdgeInsets.all(AppSpace.xxl.w),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.end,
            children: [
              Align(
                alignment: AlignmentDirectional.topStart,
                child: TextWidget(
                  ChatStrings.deleteMessage.tr(),
                  style: context.bodyLarge,
                ),
              ),
              AppSpace.xxxl.hBox,
              di<ToggleAppBarBloc>().state.messageSelectionMap.values.any(
                      (message) =>
                          int.parse('${message.senderId}') !=
                          MyDataModel.getInstance().id)
                  ? const SizedBox.shrink()
                  : AppButton.plain(
                      onTap: onDeleteForEveryone,
                      content: TextWidget(
                        ChatStrings.removeForAll.tr(),
                        style: context.bodyMedium,
                      ),
                    ),
              AppSpace.xs.hBox,
              AppButton.plain(
                onTap: onDeleteForMe,
                content: TextWidget(
                  ChatStrings.removeForMe.tr(),
                  style: context.bodyMedium,
                ),
              ),
              AppSpace.xs.hBox,
              AppButton.plain(
                onTap: () {
                  di<ToggleAppBarBloc>().add(const InitAppBarEvent());
                  context.popRoute();
                },
                content: TextWidget(
                  StringManager.cancel.tr(),
                  style: context.bodyMedium,
                ),
              ),
            ],
          ),
        ),
      );
    },
  );
}
