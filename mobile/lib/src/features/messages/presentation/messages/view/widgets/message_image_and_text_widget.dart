part of 'package:general/src/features/messages/presentation/messages/view/messages_page.dart';

class MessageImageAndTextWidget extends StatelessWidget {
  const MessageImageAndTextWidget({
    required this.entity,
    required this.params,
  });

  final MessagesEntity entity;
  final MessagesParameter params;

  @override
  Widget build(BuildContext context) {
    return _MessageShell(
      entity: entity,
      params: params,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        mainAxisSize: MainAxisSize.min,
        children: [
          GestureDetector(
            key: const ValueKey('caption_image_tap'),
            onTap: () => _tapPicture(context, entity),
            child: _MessagePicture(entity: entity),
          ),
          AppSpace.sm.hBox,
          ChatText(entity.message ?? '', mine: Methods.isMe('${entity.userId}')),
        ],
      ),
    );
  }
}
