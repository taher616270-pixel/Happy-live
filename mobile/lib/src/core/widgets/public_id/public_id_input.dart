import 'package:flutter/services.dart';

/// Search text for a public ID: trimmed, Arabic/Persian digits turned into English ones, UPPERCASE, so
/// "aaa" and "AAA" are the same search.
String normalizePublicIdQuery(String raw) {
  final out = StringBuffer();
  for (final unit in raw.trim().runes) {
    if (unit >= 0x0660 && unit <= 0x0669) {
      out.writeCharCode(0x30 + unit - 0x0660);
    } else if (unit >= 0x06F0 && unit <= 0x06F9) {
      out.writeCharCode(0x30 + unit - 0x06F0);
    } else {
      out.writeCharCode(unit);
    }
  }
  return out.toString().toUpperCase();
}

/// Keeps an ID-only field in the normal form while the user types.
class PublicIdInputFormatter extends TextInputFormatter {
  const PublicIdInputFormatter();

  @override
  TextEditingValue formatEditUpdate(
      TextEditingValue oldValue, TextEditingValue newValue) {
    final text = normalizePublicIdQuery(newValue.text).replaceAll(' ', '');
    return TextEditingValue(
      text: text,
      selection: TextSelection.collapsed(
          offset: newValue.selection.baseOffset.clamp(0, text.length)),
    );
  }
}
