import 'dart:async';

import 'package:flutter/widgets.dart';
import 'package:general/src/features/chats/common/link_preview.dart';
import 'package:general/src/features/chats/common/text_links.dart';

/// What a send takes from the composer: the card that was showing, and whether the person removed it (the server then writes none).
@immutable
class LinkPreviewChoice {
  const LinkPreviewChoice({this.preview, this.declined = false});

  static const LinkPreviewChoice none = LinkPreviewChoice();

  final LinkPreview? preview;
  final bool declined;
}

/// The card of the first link of what is being typed, shared by the composer of a private chat, a group and a channel. It waits
/// until typing pauses, asks [fetch] once per link, shows the card when there is one, and lets the person remove it with the X
/// (the link then goes as plain text). It never blocks a send: nothing here is awaited by the send, and a failure leaves no card.
class LinkPreviewDraft extends ChangeNotifier {
  LinkPreviewDraft({
    required this.fetch,
    this.skip,
    this.wait = const Duration(milliseconds: 600),
  });

  /// Gives the card of a link, or null (no data or no network).
  final Future<LinkPreview?> Function(String url) fetch;

  /// True for a link that has a card of its own in the message (an invitation): it gets no preview.
  final bool Function(String url)? skip;
  final Duration wait;

  TextEditingController? _text;
  Timer? _timer;
  String? _url;
  String? _declinedUrl;
  LinkPreview? _preview;
  int _round = 0;

  /// The card to show above the write box, or null.
  LinkPreview? get preview => _preview;

  void bind(TextEditingController text) {
    if (identical(_text, text)) return;
    _text?.removeListener(_changed);
    _text = text..addListener(_changed);
    _changed();
  }

  /// The first web link of [text] the way the server reads it: an `http(s)://` one or one that starts with `www.`.
  static String? firstLink(String text) {
    for (final span in ChatTextLinks.find(text)) {
      if (span.kind == ChatLinkKind.url) return ChatTextLinks.urlToOpen(span.text);
    }
    return null;
  }

  void _changed() {
    final String? link = firstLink(_text?.text ?? '');
    final String? url = link != null && (skip?.call(link) ?? false) ? null : link;
    if (url == _url) return;
    _url = url;
    _round++;
    _timer?.cancel();
    if (_preview != null) {
      _preview = null;
      notifyListeners();
    }
    if (url == null) {
      _declinedUrl = null;
      return;
    }
    if (url == _declinedUrl) return;
    final int round = _round;
    _timer = Timer(wait, () => _load(url, round));
  }

  Future<void> _load(String url, int round) async {
    LinkPreview? card;
    try {
      card = await fetch(url);
    } catch (_) {
      card = null;
    }
    if (round != _round || card == null) return;
    _preview = card;
    notifyListeners();
  }

  /// The X: the card goes and does not come back for this link; a different link starts over.
  void dismiss() {
    _declinedUrl = _url;
    _preview = null;
    _round++;
    _timer?.cancel();
    notifyListeners();
  }

  /// Called by the send: what the card is now, then the composer starts clean.
  LinkPreviewChoice take() {
    final choice = LinkPreviewChoice(
      preview: _preview,
      declined: _url != null && _url == _declinedUrl,
    );
    _timer?.cancel();
    _round++;
    _url = null;
    _declinedUrl = null;
    final had = _preview != null;
    _preview = null;
    if (had) notifyListeners();

    return choice;
  }

  /// A send that did not go (no network) gives back what [take] took, for the text put back in the box: the card as it was,
  /// and a removed card stays removed (the link then still goes as plain text).
  void restore(LinkPreviewChoice choice) {
    if (!choice.declined && choice.preview == null) return;
    _timer?.cancel();
    _round++;
    if (choice.declined) {
      _declinedUrl = _url;
      _preview = null;
    } else {
      _preview = choice.preview;
    }
    notifyListeners();
  }

  @override
  void dispose() {
    _timer?.cancel();
    _text?.removeListener(_changed);
    super.dispose();
  }
}
