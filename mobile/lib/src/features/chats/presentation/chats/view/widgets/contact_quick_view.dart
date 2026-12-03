import 'package:general/src/features/chats/chat_strings.dart';
import 'package:general/src/features/chats/chats.dart';

void openFullPhoto(BuildContext context, String imagePath) {
  if (imagePath.isEmpty) return;
  AppImageViewer.show(context, url: EndPoints.getImage(imagePath));
}

/// The small card of a person: the picture (a tap opens it full screen), the name, and the two things to do next.
Future<void> showContactQuickView(
  BuildContext context, {
  required String name,
  required String image,
  required String userId,
  bool hasColorName = false,
  required VoidCallback onMessage,
}) {
  return showAppBottomSheet<void>(
    context,
    child: Builder(
      builder: (sheet) => Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          AppUserRow(
            name: name,
            image: image.isEmpty ? '' : EndPoints.getImage(image),
            onImageTap: () => openFullPhoto(sheet, image),
          ),
          AppActionBar(
            children: [
              AppButton(
                label: ChatStrings.viewProfile,
                variant: AppButtonVariant.secondary,
                onPressed: () {
                  Navigator.pop(sheet);
                  Methods().userProfileNavigator(context: context, userId: userId);
                },
              ),
              AppButton(
                label: ChatStrings.message,
                onPressed: () {
                  Navigator.pop(sheet);
                  onMessage();
                },
              ),
            ],
          ),
        ],
      ),
    ),
  );
}

/// The small card of a group: the picture, the name with its member count, and the way to its info.
Future<void> showRoomQuickView(
  BuildContext context, {
  required String name,
  required String image,
  required String countLine,
  required VoidCallback onViewInfo,
}) {
  return showAppBottomSheet<void>(
    context,
    child: Builder(
      builder: (sheet) => Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          AppUserRow(
            name: name,
            image: image.isEmpty ? '' : EndPoints.getImage(image),
            onImageTap: () => openFullPhoto(sheet, image),
            id: countLine.isEmpty
                ? null
                : Text(
                    countLine,
                    style: sheet.bodySmall.colorExt(AppRole.textSecondary),
                  ),
          ),
          AppActionBar(
            children: [
              AppButton(
                label: ChatStrings.viewGroupInfo,
                onPressed: () {
                  Navigator.pop(sheet);
                  onViewInfo();
                },
              ),
            ],
          ),
        ],
      ),
    ),
  );
}
