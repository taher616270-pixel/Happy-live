part of 'package:general/src/features/messages/presentation/messages/view/messages_page.dart';

/// The full-screen view of a photo of the chat; the photo with a caption opens the same one.
void _openImageViewer(BuildContext context, MessagesEntity entity) {
  FocusManager.instance.primaryFocus?.unfocus();
  showAppBottomSheet(context, bare: true, child: AppScaffold(
      fixedDark: true,
      title: '',
      body: InteractiveViewer(
        child: Container(
          height: MediaQuery.sizeOf(context).height,
          width: MediaQuery.sizeOf(context).width,
          padding: context.paddingAll(10),
          child: (entity.albums?.isLocal ?? false) || ChatMediaStore.instance.localSync(entity.albums?.file ?? '') != null
              ? Image.file(
                  File((entity.albums?.isLocal ?? false) ? '${entity.albums?.file}' : ChatMediaStore.instance.localSync(entity.albums?.file ?? '')!.path),
                  fit: BoxFit.contain,
                )
              : ImageViewWidget(
                  url: EndPoints.getImage('${entity.albums?.file}'),
                  height: MediaQuery.sizeOf(context).height,
                  width: MediaQuery.sizeOf(context).width,
                  boxFit: BoxFit.contain,
                ),
        ),
      ),
    ),
  );
}

/// A tap on a photo: on the phone it opens full screen, else it starts the download (nothing opens from the network).
void _tapPicture(BuildContext context, MessagesEntity entity) {
  final url = entity.albums?.file ?? '';
  if ((entity.albums?.isLocal ?? false) || ChatMediaStore.instance.localSync(url) != null) {
    _openImageViewer(context, entity);
  } else {
    ChatMediaStore.instance.start(url);
  }
}

/// The picture of a message, still on the phone (with the upload ring) or uploaded.
class _MessagePicture extends StatelessWidget {
  const _MessagePicture({required this.entity});

  final MessagesEntity entity;

  @override
  Widget build(BuildContext context) {
    final double width = ScreenUtil().screenWidth / 1.80;
    if (entity.albums?.isLocal == true) {
      return SizedBox(
        height: 150.h,
        width: width,
        child: Stack(
          fit: StackFit.expand,
          children: [
            Image.file(File(entity.albums?.file ?? ''), fit: BoxFit.cover),
            _UploadOverlay(entity: entity),
          ],
        ),
      );
    }
    return MediaDownloadGate(
      key: ValueKey('photo_${entity.albums?.file}'),
      url: entity.albums?.file ?? '',
      kind: ChatMediaKind.photo,
      width: width,
      height: 150.h,
      previewUrl: entity.albums?.firstFrame,
      builder: (_, file) => Image.file(file, width: width, height: 150.h, fit: BoxFit.cover),
    );
  }
}

class _MessageImageWidget extends StatelessWidget {
  const _MessageImageWidget({
    required this.entity,
    required this.params,
  });

  final MessagesEntity entity;
  final MessagesParameter params;

  @override
  Widget build(BuildContext context) {
    return GestureDetector(
      onTap: () => _tapPicture(context, entity),
      child: _MessageShell(
        entity: entity,
        params: params,
        padded: false,
        child: _MessagePicture(entity: entity),
      ),
    );
  }
}
