import 'package:general/src/core/index.dart';

/// Text with the words the person searched for marked: every match of [query] (any case) is bold on a soft accent
/// background, the rest is the plain [style]. An empty [query] draws plain text. Nothing is searched here; the caller gives the words.
///
/// [spansOf] gives the same pieces as spans, for a line that mixes styles (a bold name followed by the words).
class AppHighlightedText extends StatelessWidget {
  const AppHighlightedText(
    this.text, {
    super.key,
    this.query,
    this.style,
    this.maxLines,
    this.overflow = TextOverflow.ellipsis,
    this.textDirection,
  });

  final String text;
  final String? query;
  final TextStyle? style;
  final int? maxLines;
  final TextOverflow overflow;
  final TextDirection? textDirection;

  /// The soft background behind a match: the accent at 28% over whatever the text sits on.
  static Color get markColor => AppRole.accent.withValues(alpha: 0.28);

  /// [text] cut at the matches of [query]. [base] is the style of the plain parts; the matches are [base] in bold on [markColor].
  static List<InlineSpan> spansOf(String text, String? query, TextStyle base) {
    final String q = (query ?? '').trim();
    if (q.isEmpty) return [TextSpan(text: text, style: base)];
    final String hay = text.toLowerCase();
    final String needle = q.toLowerCase();
    // Lower-casing can change the length of a few scripts; then the positions would not match the text, so draw it plain.
    if (hay.length != text.length || needle.isEmpty) return [TextSpan(text: text, style: base)];
    final marked = base.copyWith(fontWeight: FontWeight.w700, backgroundColor: markColor, color: AppRole.textPrimary);
    final spans = <InlineSpan>[];
    int from = 0;
    while (true) {
      final int at = hay.indexOf(needle, from);
      if (at < 0) break;
      if (at > from) spans.add(TextSpan(text: text.substring(from, at), style: base));
      spans.add(TextSpan(text: text.substring(at, at + needle.length), style: marked));
      from = at + needle.length;
    }
    if (from < text.length) spans.add(TextSpan(text: text.substring(from), style: base));
    return spans;
  }

  @override
  Widget build(BuildContext context) {
    final TextStyle base = style ?? AppText.body(context);
    return Text.rich(
      TextSpan(children: spansOf(text, query, base)),
      maxLines: maxLines,
      overflow: overflow,
      textDirection: textDirection,
    );
  }
}
