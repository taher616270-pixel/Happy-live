import 'package:general/src/core/index.dart';

/// How the wallet screens write what the server sent. Nothing is worked out: a price keeps the digits it came with, only grouped and cut to the cent.

/// A dollar figure as `$1,234.50`: thousands grouped, two decimals (the server sends dollars to the cent; a longer tail is cut, never rounded here), up to 9e15.
String moneyText(String usd) {
  final parts = usd.trim().split('.');
  final whole = parts.first.isEmpty ? '0' : parts.first;
  final cents = parts.length > 1 ? parts[1].padRight(2, '0').substring(0, 2) : '00';
  return '\$${AppNum.full(whole)}.$cents';
}

/// A dollar figure of a list or a record: whole below 100,000 (`$1,234.50`), from it the short form, cut and never rounded up (`$999.9K`). What the user
/// agrees to pay, send or receive stays [moneyText] (always whole).
String moneyFigure(String usd) {
  final whole = usd.trim().split('.').first;
  final n = AppNum.toInt64OrNull(whole.isEmpty ? '0' : whole) ?? 0;
  if (n.abs() < AppNum.compactFrom) return moneyText(usd);
  return '\$${AppNum.adaptive(usd, floor: true)}';
}

/// The same figure without the mark, for a field.
String moneyDigits(String usd) => moneyText(usd).substring(1);

/// The day and the time of a moment the server wrote (`2026-11-15 12:00`), in the words of the language: `15 Nov 2026 · 12:00` / `١٥ نوفمبر ٢٠٢٦`. A text that
/// is not a date is given back as it came, isolated so that it reads left to right inside an Arabic line.
String whenText(BuildContext context, String raw) {
  final parsed = DateTime.tryParse(raw.trim().replaceFirst(' ', 'T'));
  if (parsed == null) return AppBidi.isolateLtr(raw);
  final code = Localizations.localeOf(context).languageCode;
  try {
    // a date reads left to right inside an Arabic line: isolated, so the day does not jump to the end
    return '${AppBidi.lri}${DateFormat('d MMM y · HH:mm', code).format(parsed)}${AppBidi.pdi}';
  } catch (_) {
    return AppBidi.isolateLtr('${parsed.year}-${parsed.month.toString().padLeft(2, '0')}-${parsed.day.toString().padLeft(2, '0')} ${parsed.hour.toString().padLeft(2, '0')}:${parsed.minute.toString().padLeft(2, '0')}');
  }
}

/// `a - b` for two whole numbers written as text (coins up to 9e15 and beyond: no double); `0` when it would go below zero.
String minusText(String a, String b) {
  final x = BigInt.tryParse(a) ?? BigInt.zero;
  final y = BigInt.tryParse(b) ?? BigInt.zero;
  final d = x - y;
  return (d.isNegative ? BigInt.zero : d).toString();
}
