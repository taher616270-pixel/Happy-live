part of 'package:general/src/features/messages/presentation/messages/view/messages_page.dart';

class _MessageTextWidget extends StatelessWidget {
  const _MessageTextWidget({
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
      child: ChatText(entity.message ?? '', mine: Methods.isMe('${entity.userId}'), linkPreview: entity.linkPreview),
    );
  }
}
