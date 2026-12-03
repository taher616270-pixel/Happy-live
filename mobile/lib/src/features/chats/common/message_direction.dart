import 'package:flutter/widgets.dart';

abstract final class MessageDirection {
  const MessageDirection._();

  static final RegExp _letter = RegExp(r'\p{L}', unicode: true);

  static bool _isRtlLetter(int rune) =>
      (rune >= 0x0590 && rune <= 0x08FF) || (rune >= 0xFB1D && rune <= 0xFDFF) || (rune >= 0xFE70 && rune <= 0xFEFF);

  static TextDirection? of(String text) {
    for (final rune in text.runes) {
      if (_isRtlLetter(rune)) return TextDirection.rtl;
      if (_letter.hasMatch(String.fromCharCode(rune))) return TextDirection.ltr;
    }
    return null;
  }

  static TextDirection resolve(BuildContext context, String text) => of(text) ?? Directionality.of(context);

  static Widget wrap(BuildContext context, String text, Widget child) =>
      Directionality(textDirection: resolve(context, text), child: child);
}
