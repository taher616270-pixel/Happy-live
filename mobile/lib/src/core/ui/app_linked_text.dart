import 'package:flutter/gestures.dart';
import 'package:general/src/core/index.dart';

/// One piece of an [AppLinkedText]. With [onTap] it is drawn as a link and is tappable.
class AppTextPart {
  const AppTextPart(this.text, {this.onTap});

  final String text;
  final VoidCallback? onTap;
}

/// Text made of parts, where the parts that carry a tap are coloured, underlined and pressable.
/// It knows nothing about what a part is (link, phone, id): the caller splits the text and
/// supplies the action.
class AppLinkedText extends StatefulWidget {
  const AppLinkedText({
    super.key,
    required this.parts,
    this.style,
    this.linkColor,
    this.maxLines,
    this.overflow,
  });

  final List<AppTextPart> parts;
  final TextStyle? style;

  /// Null reads [AppRole.accentText].
  final Color? linkColor;
  final int? maxLines;
  final TextOverflow? overflow;

  @override
  State<AppLinkedText> createState() => _AppLinkedTextState();
}

class _AppLinkedTextState extends State<AppLinkedText> {
  final List<TapGestureRecognizer> _taps = [];

  void _disposeTaps() {
    for (final t in _taps) {
      t.dispose();
    }
    _taps.clear();
  }

  @override
  void dispose() {
    _disposeTaps();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    _disposeTaps();
    final Color link = widget.linkColor ?? AppRole.accentText;
    final spans = <InlineSpan>[];
    for (final part in widget.parts) {
      final onTap = part.onTap;
      if (onTap == null) {
        spans.add(TextSpan(text: part.text));
        continue;
      }
      final tap = TapGestureRecognizer()..onTap = onTap;
      _taps.add(tap);
      spans.add(TextSpan(
        text: part.text,
        recognizer: tap,
        style: TextStyle(
          color: link,
          decoration: TextDecoration.underline,
          decorationColor: link,
          fontWeight: FontWeight.w600,
        ),
      ));
    }
    return Text.rich(
      TextSpan(children: spans),
      style: widget.style ?? context.bodyMedium.colorExt(AppRole.textPrimary),
      maxLines: widget.maxLines,
      overflow: widget.overflow,
    );
  }
}
