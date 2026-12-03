part of 'package:general/src/features/messages/presentation/messages/view/messages_page.dart';

bool _isUploading(MessagesEntity e) =>
    e.messageState == MessageState.sending &&
    Methods.isMe('${e.userId}') &&
    e.clientKey != null &&
    (e.albums?.isLocal ?? false);

class _UploadOverlay extends StatelessWidget {
  const _UploadOverlay({required this.entity});

  final MessagesEntity entity;

  @override
  Widget build(BuildContext context) {
    if (!_isUploading(entity)) return const SizedBox.shrink();
    final key = entity.clientKey!;
    return ColoredBox(
      key: const ValueKey('upload_overlay'),
      color: AppRole.coverGlass,
      child: Center(
        child: ValueListenableBuilder<double>(
          valueListenable: MediaUploadProgress.of(key),
          builder: (context, progress, _) => GestureDetector(
            key: const ValueKey('upload_cancel'),
            behavior: HitTestBehavior.opaque,
            onTap: () => di<ChatRepository>().cancelUpload(key),
            child: Stack(
              alignment: Alignment.center,
              children: [
                AppProgress.circular(value: progress < 0.03 ? 0.03 : progress, size: 46.w, color: AppRole.fixedDarkText),
                Icon(Icons.close, color: AppRole.fixedDarkText, size: 20.w),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
