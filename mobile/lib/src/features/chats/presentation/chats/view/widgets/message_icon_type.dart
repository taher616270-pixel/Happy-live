import 'package:general/src/features/chats/chat_strings.dart';
import 'package:general/src/features/chats/common/message_content_type.dart';
import 'package:general/src/features/chats/common/message_direction.dart';
import 'package:general/src/core/index.dart';

class MessageIconType extends StatelessWidget {
  const MessageIconType({
    super.key,
    required this.type,
    required this.message,
  });
  final String type;
  final String message;

  @override
  Widget build(BuildContext context) {
    switch (type) {
      case 'img':
        return Row(
          children: [
            AppSvgIcon(AppSvg.image, size: 18, color: ColorManager.secondaryText),
            AppSpace.xs.wBox,
            TextWidget(
              StringManager.photo.tr(),
              style: AppText.preview(context, color: ColorManager.secondaryText),
            ),
          ],
        );
      case 'voice':
        return Row(
          children: [
            AppSvgIcon(AppSvg.mic, size: 18, color: ColorManager.secondaryText),
            TextWidget(
              ChatStrings.voice.tr(),
              style: AppText.preview(context, color: ColorManager.secondaryText),
            ),
          ],
        );
      case 'video':
        return Row(
          children: [
            AppSvgIcon(AppSvg.video, size: 18, color: ColorManager.secondaryText),
            TextWidget(
              ChatStrings.video.tr(),
              style: AppText.preview(context, color: ColorManager.secondaryText),
            ),
          ],
        );
      case 'unsupported':
        return TextWidget(
          ChatStrings.unsupportedMessage.tr(),
          maxLines: 1,
          overflow: TextOverflow.ellipsis,
          style: AppText.preview(context),
        );
      case 'file':
        return Row(
          children: [
            AppSvgIcon(AppSvg.file, size: 18, color: ColorManager.secondaryText),
            TextWidget(
              ChatStrings.file.tr(),
              style: AppText.preview(context, color: ColorManager.secondaryText),
            ),
          ],
        );
      default:
        final icon = MessageContentType.previewIconOfListWire(type);
        if (icon != null) {
          return Row(
            children: [
              AppSvgIcon(icon, size: 18, color: ColorManager.secondaryText),
              TextWidget(
                MessageContentType.previewLineOfListWire(type),
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: AppText.preview(context, color: ColorManager.secondaryText),
              ),
            ],
          );
        }
        final glyph = MessageContentType.previewLineOfListWire(type);
        final shown = glyph.isNotEmpty ? glyph : message;
        return Align(
          alignment: AlignmentDirectional.centerStart,
          child: MessageDirection.wrap(
            context,
            shown,
            TextWidget(
              shown,
              maxLines: 1,
              style: AppText.preview(context),
              overflow: TextOverflow.ellipsis,
            ),
          ),
        );
    }
  }
}
