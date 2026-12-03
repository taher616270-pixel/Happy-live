/// The gift announcement as it travels on the chat wire.
///
/// A gift is announced by pushing an ordinary chat message whose text is a
/// fixed Arabic sentence — the backend writes it for the place and for
/// lucky gifts, `LiveGiftTransport` writes its own copy for the place —
/// and every renderer localizes it on the way to the screen. That sentence is
/// a PROTOCOL, not display text: it is already sitting in the chat history of
/// live customers, so its wording can never change without leaving those old
/// lines unreadable. Readers may only ever gain patterns, never lose one.
///
/// Parsing lives here because the two renderers are two separate
/// classes typed against two different chat kits, and a pattern taught to one
/// silently missed the other.
class GiftChatLine {
  const GiftChatLine._({
    required this.count,
    required this.price,
    required this.recipient,
    required this.isLucky,
  });

  /// How many copies of the gift were sent.
  final int count;

  /// The total value announced in the line.
  final int price;

  /// The recipient exactly as it appears on the wire. May be the whole-place
  /// sentinel — read [isWholeAudience] before showing it.
  final String recipient;

  /// A lucky gift, which the backend announces with its own wording.
  final bool isLucky;

  /// The backend writes this word in the recipient slot when a gift went to
  /// the whole place (`LuckyEngine::getReceiverName`). It is a sentinel, not a
  /// name: showing it verbatim leaves one Arabic word inside an otherwise
  /// translated sentence for the other five languages.
  static const String wholeAudienceSentinel = 'الغرفة'; // i18n-ok: the backend's wire value, compared and never shown

  bool get isWholeAudience => recipient == wholeAudienceSentinel;

  /// Lucky gifts read "ارسل هدية حظ", so they never matched [_arabic] and used
  /// to fall through to the raw-text branch — the Arabic wire text reached
  /// every language. Tried first: its wording contains the plain one's.
  static final RegExp _arabicLucky = RegExp(
    r'^(\d+)\s*x\s*ارسل هدية حظ\s*قيمتها\s*(\d+)\s*الى\s*(.+)$',
    caseSensitive: false,
  );

  static final RegExp _arabic = RegExp(
    r'^(\d+)\s*x\s*ارسل هدية\s*قيمتها\s*(\d+)\s*الى\s*(.+)$',
    caseSensitive: false,
  );

  /// An English wording that older senders put on the wire. Nothing writes it
  /// today; it stays readable so history keeps rendering.
  static final RegExp _english = RegExp(
    r'^(\d+)\s*x\s*Send a gift\s*its value\s*(\d+)\s*to\s*(.+)$',
    caseSensitive: false,
  );

  static final RegExp _mentionsGift = RegExp(
    r'ارسل هدية\s+قيمتها|ارسل هدية حظ\s+قيمتها|Send a gift its value',
  );

  /// Whether the text announces a gift at all. Deliberately looser than
  /// [parse]: a line that reads like a gift but does not parse is shown as it
  /// arrived rather than run through the ordinary comment path.
  static bool mentionsGift(String text) => _mentionsGift.hasMatch(text);

  /// Reads a gift line, or returns null when the text is not one.
  static GiftChatLine? parse(String text) {
    final normalized = text.trim();

    final lucky = _arabicLucky.firstMatch(normalized);
    if (lucky != null) return _from(lucky, isLucky: true);

    final arabic = _arabic.firstMatch(normalized);
    if (arabic != null) return _from(arabic, isLucky: false);

    final english = _english.firstMatch(normalized);
    if (english != null) return _from(english, isLucky: false);

    return null;
  }

  static GiftChatLine _from(RegExpMatch match, {required bool isLucky}) =>
      GiftChatLine._(
        count: int.tryParse(match.group(1)?.trim() ?? '') ?? 0,
        price: int.tryParse(match.group(2)?.trim() ?? '') ?? 0,
        recipient: match.group(3)?.trim() ?? '',
        isLucky: isLucky,
      );
}
