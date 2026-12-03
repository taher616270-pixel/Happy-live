part of 'package:general/src/features/messages/presentation/messages/view/messages_page.dart';

/// What the attach panel's rows do in a private chat: pick from the gallery or the camera, or a video, preview it, then send.
class _MediaPicker {
  const _MediaPicker(this.params);

  final MessagesParameter params;

  Future<void> pickImage({bool camera = true}) async {
    final result = await Methods.pickImageSafely(
      ImagePicker(),
      source: camera ? ImageSource.camera : ImageSource.gallery,
    );
    if (result == null) return;
    await _preview(File(result.path), isVideo: false);
  }

  Future<void> pickVideo() async {
    final picked = await FilePicker.pickFiles(type: FileType.video, allowMultiple: false);
    final path = picked?.files.firstOrNull?.path;
    if (path == null) return;
    await _preview(File(path), isVideo: true);
  }

  Future<void> _preview(File file, {required bool isVideo}) async {
    final context = navKey.currentContext;
    if (context == null || !context.mounted) return;
    final chosen = await MediaPreviewScreen.open(context, file: file, isVideo: isVideo);
    if (chosen == null) return;
    di<SendMessagesBloc>().add(
      SendPickedMediaEvent(
        userId: params.userId,
        chatId: params.conversationId,
        file: chosen.file,
        isVideo: chosen.isVideo,
        caption: chosen.caption,
        thumbPath: chosen.thumb?.path,
        duration: chosen.duration,
      ),
    );
  }
}
