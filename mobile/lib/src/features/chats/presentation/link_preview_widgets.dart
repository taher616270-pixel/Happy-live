import 'package:general/src/core/index.dart';
import 'package:general/src/features/chats/api.dart' show ChatLinks;
import 'package:general/src/features/chats/chat_strings.dart';
import 'package:general/src/features/chats/common/chat_link_actions.dart';
import 'package:general/src/features/chats/common/link_preview.dart';
import 'package:general/src/features/chats/common/link_preview_draft.dart';
import 'package:general/src/features/chats/common/text_links.dart';
import 'package:general/src/features/chats/data/link_preview_service.dart';

/// The draft of a composer: it follows [text], asks the server for the card of the first link and leaves out a link that has a card
/// of its own (a group or channel invitation). Dispose it with the composer.
LinkPreviewDraft chatLinkDraft(TextEditingController text) => LinkPreviewDraft(
      fetch: (url) => di<LinkPreviewService>().preview(url),
      skip: (url) => ChatLinks.handlerFor(url) != null,
    )..bind(text);

/// Builds [builder] with the picture of a card, or with null when the card has none or the picture could not be loaded: a card
/// never keeps an empty box where its picture should be. The picture is the one the server stored (a small JPEG of its own),
/// never the picture of the site the link points at.
class _WithPicture extends StatefulWidget {
  const _WithPicture({required this.image, required this.builder});

  final String? image;
  final Widget Function(Widget? picture) builder;

  @override
  State<_WithPicture> createState() => _WithPictureState();
}

class _WithPictureState extends State<_WithPicture> {
  /// The picture that failed to load: a failed load draws nothing and says so, so the card closes the box (`hideStates` would hide a picture that loaded too).
  String? _failedFor;

  @override
  Widget build(BuildContext context) {
    final image = widget.image;
    if (image == null || image.isEmpty || _failedFor == image) return widget.builder(null);
    return widget.builder(
      ImageViewWidget(
        key: ValueKey(image),
        url: EndPoints.getImage(image),
        boxFit: BoxFit.cover,
        oneShot: true,
        detectError: () {
          if (mounted && _failedFor != image) setState(() => _failedFor = image);
        },
      ),
    );
  }
}

/// The card of the link of a message, above its words, in the private chat, a group and a channel. A tap opens the link the way a
/// tap on the link in the text does (an invitation link opens its own sheet).
class ChatLinkCard extends StatelessWidget {
  const ChatLinkCard({super.key, required this.preview, this.mine = false});

  final LinkPreview preview;
  final bool mine;

  @override
  Widget build(BuildContext context) {
    return _WithPicture(
      image: preview.image,
      builder: (picture) => AppLinkCard(
        title: preview.title,
        domain: preview.domain,
        description: preview.description,
        image: picture,
        mine: mine,
        semanticLabel: ChatStrings.openLink.tr(),
        onTap: () => ChatLinkActions.open(
          context,
          ChatLinkSpan(0, preview.url.length, ChatLinkKind.url, preview.url),
        ),
      ),
    );
  }
}

/// The preview above the write box while a link is typed, with its X; nothing while there is no card. Put it in the composer's
/// preview slot (above the reply quote).
class ChatLinkPreviewBar extends StatelessWidget {
  const ChatLinkPreviewBar({super.key, required this.draft});

  final LinkPreviewDraft draft;

  @override
  Widget build(BuildContext context) {
    return ListenableBuilder(
      listenable: draft,
      builder: (context, _) {
        final card = draft.preview;
        if (card == null) return const SizedBox.shrink();
        return _WithPicture(
          image: card.image,
          builder: (picture) => AppLinkPreviewBar(
            title: card.title,
            domain: card.domain,
            image: picture,
            closeLabel: ChatStrings.removeLinkPreview.tr(),
            onClose: draft.dismiss,
          ),
        );
      },
    );
  }
}
