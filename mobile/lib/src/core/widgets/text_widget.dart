import 'package:general/src/core/index.dart';

class TextWidget extends StatelessWidget {
  const TextWidget(
    this.text, {
    super.key,
    this.textAlign = TextAlign.start,
    this.maxLines,
    this.overflow,
    this.style,
    this.isTranslate = true,
    this.padding,
  });

  final String text;
  final int? maxLines;
  final bool isTranslate;
  final EdgeInsetsGeometry? padding;
  final TextOverflow? overflow;
  final TextStyle? style;

  final TextAlign? textAlign;

  /// The string [TextWidget] draws for [text]: translated unless [translate] is false, then cleaned for display. Anything that has to say
  /// the same words as the drawn text (a screen reader's label) takes them from here.
  static String resolve(String text, {bool translate = true}) => (translate ? tr(text) : text).sanitizedForDisplay;

  @override
  Widget build(BuildContext context) {
    final defaultStyle = (style ?? context.bodyMedium).copyWith(
      fontFamily: 'AppFont',
      fontFamilyFallback: const ['sans-serif'],
    );

    // Strip lone UTF-16 surrogates / bidi overrides / control chars before the
    // string reaches the native paragraph builder. Malformed user content (the
    // _NativeParagraphBuilder.addText "string is not well-formed UTF-16" crash)
    // would otherwise abort layout for the whole frame. Clean text is returned
    // unchanged (no allocation), so this is free for the common case.
    final resolved = resolve(text, translate: isTranslate);

    return Padding(
      padding: padding ?? context.paddingZero(),
      child: Text(
        resolved,
        textAlign: textAlign,
        maxLines: maxLines,
        overflow: overflow,
        style: defaultStyle,
      ),
    );
  }
}
