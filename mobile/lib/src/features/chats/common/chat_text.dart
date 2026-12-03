import 'package:general/src/core/index.dart';
import 'package:general/src/features/chats/api.dart';
import 'package:general/src/features/chats/chat_strings.dart';
import 'package:general/src/features/chats/common/chat_link_actions.dart';
import 'package:general/src/features/chats/common/link_preview.dart';
import 'package:general/src/features/chats/presentation/link_preview_widgets.dart';
import 'package:general/src/features/chats/common/message_direction.dart';
import 'package:general/src/features/chats/common/text_links.dart';

/// The words of a message, one component for every kind: a text, the caption of a picture, a video or a file, what is
/// said in a group or a channel, and a quoted reply. The kit draws it ([AppExpandableText]: it folds to [collapsedLines]
/// only when the text really needs more lines at the width it has, with a "more" / "less" toggle); the chat only says
/// which parts are links, phone numbers and ids and what a tap on each does. The side follows the language.
class ChatText extends StatelessWidget {
  const ChatText(
    this.text, {
    super.key,
    this.collapsedLines = 9,
    this.mine = false,
    this.style,
    this.linkPreview,
  });

  final String text;

  /// The card of the link in the text, as the server wrote it: drawn above the words. Null draws the words alone.
  /// A link an add-on owns (an invitation) has its own card or sheet, so the card of the page behind it is never drawn, also for a card an old message kept.
  final LinkPreview? linkPreview;

  /// The text sits in a message of mine (filled with the accent), so links and the toggle use the on-accent ink.
  final bool mine;

  /// A text that needs more lines than this folds with a read-more toggle.
  final int collapsedLines;
  final TextStyle? style;

  /// The parts of [text] with the tap of each link, phone number and id (the kit draws them).
  static List<AppTextPart> partsOf(BuildContext context, String text) {
    final links = ChatTextLinks.find(text);
    if (links.isEmpty) return [AppTextPart(text)];
    final parts = <AppTextPart>[];
    var at = 0;
    for (final link in links) {
      if (link.start > at) parts.add(AppTextPart(text.substring(at, link.start)));
      parts.add(AppTextPart(link.text, onTap: () => ChatLinkActions.open(context, link)));
      at = link.end;
    }
    if (at < text.length) parts.add(AppTextPart(text.substring(at)));
    return parts;
  }

  @override
  Widget build(BuildContext context) {
    final shown = text.sanitizedForDisplay;
    final card = ChatLinks.cardFor(context, shown, mine: mine);
    if (card != null) return card;
    final words = AppExpandableText(
      parts: ChatText.partsOf(context, shown),
      moreLabel: ChatStrings.readMore.tr(),
      lessLabel: StringManager.showLess.tr(),
      maxLines: collapsedLines,
      style: style,
      onInk: mine,
      textDirection: MessageDirection.resolve(context, shown),
    );
    final preview = linkPreview != null && ChatLinks.handlerFor(linkPreview!.url) == null ? linkPreview : null;
    if (preview == null) return words;
    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        ChatLinkCard(key: const ValueKey('chat_link_card'), preview: preview, mine: mine),
        AppSpace.sm.hBox,
        words,
      ],
    );
  }
}
