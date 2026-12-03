enum ChatLinkKind { url, phone, id }

class ChatLinkSpan {
  const ChatLinkSpan(this.start, this.end, this.kind, this.text);

  final int start;
  final int end;
  final ChatLinkKind kind;
  final String text;
}

/// Finds what a chat message lets the reader tap: a web link (`http`/`https` only), a phone number and a 7 or 8 digit UID.
/// Any other number is plain text that is copied. Nothing is requested while the message is drawn.
abstract final class ChatTextLinks {
  static final RegExp _pattern = RegExp(
    r'((?:https?://|www\.)[^\s<>"]+)|((?<![\w+@/])\+?[0-9](?:[\s\-.()]?[0-9]){4,14}(?![\w]))',
    caseSensitive: false,
  );
  static const String _trailing = '.,;:!?)]}\'"،؛؟'; // i18n-ok: punctuation trimmed off a link, never drawn

  static List<ChatLinkSpan> find(String text) {
    final found = <ChatLinkSpan>[];
    for (final m in _pattern.allMatches(text)) {
      final url = m.group(1);
      if (url != null) {
        var end = m.end;
        while (end > m.start + 1 && _trailing.contains(text[end - 1])) {
          end--;
        }
        final raw = text.substring(m.start, end);
        if (!_hasHost(raw)) continue;
        found.add(ChatLinkSpan(m.start, end, ChatLinkKind.url, raw));
        continue;
      }
      final raw = m.group(2)!;
      if (_isPhone(raw)) {
        found.add(ChatLinkSpan(m.start, m.end, ChatLinkKind.phone, raw));
      } else if (_isUid(raw)) {
        found.add(ChatLinkSpan(m.start, m.end, ChatLinkKind.id, raw));
      }
    }
    return found;
  }

  /// The address a url span opens: `www.` gets its `https://`.
  static String urlToOpen(String text) =>
      text.toLowerCase().startsWith('http') ? text : 'https://$text';

  /// The digits of a phone number with its leading `+` or `00` removed (what a wa.me link wants).
  static String internationalDigits(String phone) {
    var digits = phone.replaceAll(RegExp(r'[^0-9]'), '');
    if (digits.startsWith('00')) digits = digits.substring(2);
    return digits;
  }

  /// The number as a dialler takes it: digits and a leading `+`.
  static String dialable(String phone) {
    final plus = phone.trimLeft().startsWith('+') ? '+' : '';
    return plus + phone.replaceAll(RegExp(r'[^0-9]'), '');
  }

  /// A phone number starts with `+` or `0` (8 to 15 digits) or is a long run of 11 to 15 digits; the 5 to 10 digits of an ID are not.
  static bool _isPhone(String raw) {
    final digits = raw.replaceAll(RegExp(r'[^0-9]'), '');
    if ((raw.startsWith('+') || raw.startsWith('0')) && digits.length >= 8 && digits.length <= 15) return true;
    return RegExp(r'^[0-9]+$').hasMatch(raw) && digits.length >= 11 && digits.length <= 15;
  }

  /// A UID is 7 or 8 plain digits that do not start with `0`; the lookup happens only when it is tapped.
  static bool _isUid(String raw) => RegExp(r'^[1-9][0-9]{6,7}$').hasMatch(raw);

  static bool _hasHost(String raw) {
    final uri = Uri.tryParse(urlToOpen(raw));
    if (uri == null || !(uri.scheme == 'http' || uri.scheme == 'https')) return false;
    return uri.host.contains('.') || uri.host == 'localhost';
  }
}
