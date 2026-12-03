import 'package:general/src/features/gift/gift_strings.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/gift/presentation/messages/gift_chat_line.dart';

/// A gift announcement in the place chat, in the reader's language. The wire
/// text is the protocol ([GiftChatLine]); this is its one drawing, for the
/// audio and the place alike. A line that reads like a gift but does not
/// parse is shown as it arrived.
class GiftChatLineView extends StatelessWidget {
  const GiftChatLineView({super.key, required this.text, required this.fontSize});

  final String text;
  final double fontSize;

  static final RegExp _mention = RegExp(r'@\w+');

  /// The line in the reader's language; null when [wire] is not a gift line.
  static String? localized(String wire) {
    if (!GiftChatLine.mentionsGift(wire)) return null;
    final gift = GiftChatLine.parse(wire);
    if (gift == null) return wire;

    return (gift.isLucky
            ? GiftStrings.chatSendLuckyGiftLine
            : GiftStrings.chatSendGiftLine)
        .tr(namedArgs: {
      'count': '${gift.count}',
      'price': '${gift.price}',
      'name': gift.isWholeAudience ? GiftStrings.allSeats.tr() : gift.recipient,
    });
  }

  @override
  Widget build(BuildContext context) {
    final line = (localized(text) ?? text).sanitizedForDisplay;
    final mentionStyle =
        context.bodyMedium.size(fontSize).colorExt(AppRole.gold);
    final defaultStyle =
        context.bodyMedium.size(fontSize).colorExt(AppRole.onDark);
    final spans = <TextSpan>[];
    line.splitMapJoin(
      _mention,
      onMatch: (m) {
        spans.add(TextSpan(text: m[0], style: mentionStyle));
        return '';
      },
      onNonMatch: (rest) {
        spans.add(TextSpan(text: rest, style: defaultStyle));
        return '';
      },
    );
    return Padding(
      padding: context.paddingSymmetric(horizontal: AppSpace.sm),
      child: Text.rich(TextSpan(children: spans)),
    );
  }
}
