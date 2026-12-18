/// Big-number handling for coins, diamonds, points, exp, balances, prices,
/// targets and ranking totals. Everything here is exact up to Dart's 64-bit
/// int (clients run $1 = 10-50 million coins, so values reach 9e15 and past):
/// no value goes through a `double` unless the wire itself sent one.
abstract final class AppNum {
  /// Largest integer a JSON double (and so the server's float columns) still
  /// holds without losing a unit: 2^53 - 1.
  static const int maxExactDouble = 9007199254740991;

  static const List<(int, String)> _units = [
    (1000000000000000, 'Q'),
    (1000000000000, 'T'),
    (1000000000, 'B'),
    (1000000, 'M'),
    (1000, 'K'),
  ];

  static final RegExp _plain = RegExp(r'^([+-]?)(\d*)(?:\.(\d*))?$');
  static final RegExp _scientific = RegExp(r'^[+-]?(?:\d+\.?\d*|\.\d+)[eE][+-]?\d+$');

  /// Reads [v] (int, double, numeric String such as "100000000000.00",
  /// "1,000", "1.0E+10", Arabic-Indic digits) as a whole number. A fraction
  /// is dropped toward zero; null, a blank, non-numeric text, NaN, infinity
  /// and anything past the int64 range give null.
  static int? toInt64OrNull(Object? v) {
    final parts = _split(v);
    if (parts == null) return null;
    final whole = int.tryParse('${parts.negative ? '-' : ''}${parts.whole}');
    return whole;
  }

  /// [toInt64OrNull], or [fallback] when [v] is not a number.
  static int toInt64(Object? v, {int fallback = 0}) => toInt64OrNull(v) ?? fallback;

  /// Where [adaptive] starts to shorten: below it the whole number shows with
  /// grouping (99,999), from it the short form shows (100K). One value for the
  /// whole app.
  static const int compactFrom = 100000;

  /// The same, for a place too narrow for six digits.
  static const int compactFromTight = 10000;

  /// A figure that adapts to its size: a small value
  /// is written in full with grouping (1,250), a big one shortens (12.5K,
  /// 1.2M, 1B). Fractions are dropped (a balance is whole). Set [tight] for a
  /// narrow spot: it shortens from 10,000. [maxFractionDigits] keeps that many
  /// fraction digits on the full form (a dollar amount's cents); the short
  /// form is unchanged. [floor] cuts the short form instead of rounding it
  /// (see [compact]).
  static String adaptive(
    Object? v, {
    bool tight = false,
    int maxFractionDigits = 0,
    bool floor = false,
    String separator = ',',
    bool arabicDigits = false,
    bool isolate = false,
  }) {
    final n = toInt64OrNull(v);
    final from = tight ? compactFromTight : compactFrom;
    if (n == null || n.abs() < from) {
      return full(
        v,
        separator: separator,
        maxFractionDigits: maxFractionDigits,
        arabicDigits: arabicDigits,
        isolate: isolate,
      );
    }
    return compact(v, floor: floor, arabicDigits: arabicDigits, isolate: isolate);
  }

  /// Short form: 999, 1.2K, 35M, 1.5B, 3T, 9Q. Rounds half up to one decimal
  /// and drops a ".0" (1,250,000 is 1.3M, 1,000,986,508 is 1B), carries into
  /// the next unit (999,950 is 1M, never 1000K), signs a negative. Below 1000
  /// a fraction keeps up to two digits. Not a number gives "0". [floor] cuts
  /// toward zero instead (5,964,575 is 5.9M, 999,999 is 999.9K): an achieved
  /// or paid figure never reads more than it is.
  static String compact(Object? v, {bool floor = false, bool arabicDigits = false, bool isolate = false}) {
    final parts = _split(v);
    if (parts == null) return _finish('0', arabicDigits, isolate);
    final whole = int.tryParse(parts.whole) ?? 0;
    var body = whole.toString();
    for (var i = 0; i < _units.length; i++) {
      final (unit, _) = _units[i];
      if (whole < unit) continue;
      var u = i;
      var step = _units[u].$1 ~/ 10;
      var tenths = whole ~/ step + (!floor && whole % step * 2 >= step ? 1 : 0);
      if (tenths >= 10000 && u > 0) {
        u -= 1;
        step = _units[u].$1 ~/ 10;
        tenths = whole ~/ step + (whole % step * 2 >= step ? 1 : 0);
      }
      body = '${tenths ~/ 10}${tenths % 10 == 0 ? '' : '.${tenths % 10}'}${_units[u].$2}';
      break;
    }
    if (whole < 1000) {
      final frac = parts.fraction.length > 2 ? parts.fraction.substring(0, 2) : parts.fraction;
      final trimmed = frac.replaceFirst(RegExp(r'0+$'), '');
      if (trimmed.isNotEmpty) body = '$body.$trimmed';
    }
    final signed = parts.negative && body != '0';
    final out = signed ? '-$body' : body;
    return _finish(out, arabicDigits, isolate);
  }

  /// Full form with grouping: 100,000,000,000. [maxFractionDigits] keeps that
  /// many fraction digits at most (trailing zeros dropped); 0 truncates.
  static String full(
    Object? v, {
    String separator = ',',
    int maxFractionDigits = 0,
    bool arabicDigits = false,
    bool isolate = false,
  }) {
    final parts = _split(v);
    if (parts == null) return _finish('0', arabicDigits, isolate);
    final digits = (int.tryParse(parts.whole) ?? 0).toString();
    final grouped = StringBuffer();
    for (var i = 0; i < digits.length; i++) {
      if (i > 0 && (digits.length - i) % 3 == 0) grouped.write(separator);
      grouped.write(digits[i]);
    }
    var frac = '';
    if (maxFractionDigits > 0) {
      final cut = parts.fraction.length > maxFractionDigits
          ? parts.fraction.substring(0, maxFractionDigits)
          : parts.fraction;
      frac = cut.replaceFirst(RegExp(r'0+$'), '');
    }
    final nonZero = digits != '0' || frac.isNotEmpty;
    final sign = parts.negative && nonZero ? '-' : '';
    return _finish('$sign$grouped${frac.isEmpty ? '' : '.$frac'}', arabicDigits, isolate);
  }

  static String _finish(String s, bool arabicDigits, bool isolate) {
    var out = s;
    if (arabicDigits) {
      const ar = '٠١٢٣٤٥٦٧٨٩';
      out = out.replaceAllMapped(RegExp(r'\d'), (m) => ar[int.parse(m[0]!)]);
      out = out.replaceAll(',', '٬').replaceAll('.', '٫');
    }
    // Left-to-right isolate: a sign or suffix never hops to the wrong side of
    // the digits when the text sits inside Arabic.
    return isolate ? '\u2066$out\u2069' : out;
  }

  static ({bool negative, String whole, String fraction})? _split(Object? v) {
    if (v == null) return null;
    String s;
    if (v is int) {
      s = v.toString();
    } else if (v is double) {
      if (v.isNaN || v.isInfinite) return null;
      if (v.abs() >= 9.2e18) return null;
      s = v.toString();
    } else {
      s = v.toString();
    }
    s = _asciiDigits(s.trim()).replaceAll(',', '').replaceAll('٬', '').replaceAll('٫', '.').replaceAll(' ', '');
    if (s.isEmpty) return null;
    if (_scientific.hasMatch(s)) {
      final d = double.tryParse(s);
      if (d == null || d.isNaN || d.isInfinite || d.abs() >= 9.2e18) return null;
      final t = d.truncate();
      return (negative: t < 0, whole: t.abs().toString(), fraction: '');
    }
    final m = _plain.firstMatch(s);
    if (m == null) return null;
    final whole = m.group(2) ?? '';
    final fraction = m.group(3) ?? '';
    if (whole.isEmpty && fraction.isEmpty) return null;
    final normalized = whole.replaceFirst(RegExp(r'^0+(?=\d)'), '');
    final w = normalized.isEmpty ? '0' : normalized;
    if (int.tryParse(w) == null) return null;
    return (negative: m.group(1) == '-', whole: w, fraction: fraction);
  }

  static String _asciiDigits(String s) {
    if (!RegExp('[٠-٩۰-۹]').hasMatch(s)) return s;
    return s.replaceAllMapped(RegExp('[٠-٩۰-۹]'), (m) {
      final c = m[0]!.codeUnitAt(0);
      return String.fromCharCode(48 + (c >= 0x06F0 ? c - 0x06F0 : c - 0x0660));
    });
  }
}
