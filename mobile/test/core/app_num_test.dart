import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/utils/app_num.dart';
import 'package:general/src/core/widgets/app_num_text.dart';

const _hundredBillion = 100000000000;
const _nineE15 = 9000000000000000;

void main() {
  group('toInt64', () {
    test('100 billion and 9e15 survive from int, double and string', () {
      for (final v in <Object>[_hundredBillion, _hundredBillion.toDouble(), '100000000000', '100000000000.00', '100,000,000,000', '1.0E+11', 1e11]) {
        expect(AppNum.toInt64(v), _hundredBillion, reason: '$v');
      }
      for (final v in <Object>[_nineE15, _nineE15.toDouble(), '9000000000000000', '9000000000000000.50', '9e15', '٩٠٠٠٠٠٠٠٠٠٠٠٠٠٠٠']) {
        expect(AppNum.toInt64(v), _nineE15, reason: '$v');
      }
    });
    test('E-notation with a fraction', () {
      expect(AppNum.toInt64('1.99E+2'), 199);
      expect(AppNum.toInt64('1.0e11'), 100000000000);
    });
    test('exact where a double is not: 9007199254740993 as text', () {
      expect(AppNum.toInt64('9007199254740993'), 9007199254740993);
    });
    test('negative and fractions truncate toward zero', () {
      expect(AppNum.toInt64(-100000000000), -100000000000);
      expect(AppNum.toInt64('-12.9'), -12);
      expect(AppNum.toInt64(12.9), 12);
      expect(AppNum.toInt64('.5'), 0);
      expect(AppNum.toInt64('-9000000000000000.99'), -_nineE15);
    });
    test('not a number gives the fallback', () {
      for (final v in <Object?>[null, '', '  ', 'abc', '12abc', double.nan, double.infinity, '99999999999999999999', 1e30, '--1', '.']) {
        expect(AppNum.toInt64OrNull(v), isNull, reason: '$v');
      }
      expect(AppNum.toInt64('x', fallback: 7), 7);
    });
  });

  group('compact', () {
    test('tiers', () {
      expect(AppNum.compact(0), '0');
      expect(AppNum.compact(999), '999');
      expect(AppNum.compact(1000), '1K');
      expect(AppNum.compact(1999), '2K');
      expect(AppNum.compact(1949), '1.9K');
      expect(AppNum.compact(35000000), '35M');
      expect(AppNum.compact(1200000000), '1.2B');
      expect(AppNum.compact(_hundredBillion), '100B');
      expect(AppNum.compact(3000000000000), '3T');
      expect(AppNum.compact(_nineE15), '9Q');
      expect(AppNum.compact('9000000000000000.00'), '9Q');
      expect(AppNum.compact(9999999999999999), '10Q');
    });
    test('negative, fractions, junk', () {
      expect(AppNum.compact(-1500000), '-1.5M');
      expect(AppNum.compact(-_nineE15), '-9Q');
      expect(AppNum.compact(12.5), '12.5');
      expect(AppNum.compact('0.456'), '0.45');
      expect(AppNum.compact(-0.001), '0');
      expect(AppNum.compact('abc'), '0');
      expect(AppNum.compact(null), '0');
    });
    test('arabic digits and isolate', () {
      expect(AppNum.compact(1500, arabicDigits: true), '١٫٥K');
      expect(AppNum.compact(-5, isolate: true), '\u2066-5\u2069');
    });
  });

  group('compact rounds, carries and never shows a useless decimal', () {
    test('half up to one decimal', () {
      expect(AppNum.compact(1250000), '1.3M');
      expect(AppNum.compact(1240000), '1.2M');
      expect(AppNum.compact(1000986508), '1B');
      expect(AppNum.compact(1050000000), '1.1B');
      expect(AppNum.compact(-1250000), '-1.3M');
    });
    test('carries into the next unit instead of 1000K', () {
      expect(AppNum.compact(999949), '999.9K');
      expect(AppNum.compact(999950), '1M');
      expect(AppNum.compact(999999999), '1B');
      expect(AppNum.compact(999999999999999), '1Q');
    });
  });

  group('adaptive (dynamic)', () {
    test('small in full with grouping, big shortened', () {
      expect(AppNum.adaptive(0), '0');
      expect(AppNum.adaptive(999), '999');
      expect(AppNum.adaptive(1250), '1,250');
      expect(AppNum.adaptive(99999), '99,999');
      expect(AppNum.adaptive(100000), '100K');
      expect(AppNum.adaptive(125000), '125K');
      expect(AppNum.adaptive(12500000), '12.5M');
      expect(AppNum.adaptive(1000986508), '1B');
      expect(AppNum.adaptive(_nineE15), '9Q');
      expect(AppNum.adaptive('100000000000.00'), '100B');
    });
    test('the boundary is one constant, tight starts at 10,000', () {
      expect(AppNum.compactFrom, 100000);
      expect(AppNum.adaptive(9999, tight: true), '9,999');
      expect(AppNum.adaptive(10000, tight: true), '10K');
      expect(AppNum.adaptive(12500, tight: true), '12.5K');
      expect(AppNum.adaptive(12500), '12,500');
    });
    test('negative follows the same boundary', () {
      expect(AppNum.adaptive(-99999), '-99,999');
      expect(AppNum.adaptive(-100000), '-100K');
      expect(AppNum.adaptive(-1250000), '-1.3M');
    });
    test('junk is 0, fraction below the boundary is dropped', () {
      expect(AppNum.adaptive(null), '0');
      expect(AppNum.adaptive('abc'), '0');
      expect(AppNum.adaptive('1250.9'), '1,250');
    });
    test('maxFractionDigits keeps cents on the full form only, default unchanged', () {
      expect(AppNum.adaptive(1250.75), '1,250');
      expect(AppNum.adaptive(1250.75, maxFractionDigits: 2), '1,250.75');
      expect(AppNum.adaptive(-1250.75, maxFractionDigits: 2), '-1,250.75');
      expect(AppNum.adaptive(9999.5, tight: true, maxFractionDigits: 2), '9,999.5');
      expect(AppNum.adaptive(250000.5, maxFractionDigits: 2), '250K');
    });
    test('floor cuts the short form, never rounds an achieved or paid figure up; default still rounds', () {
      expect(AppNum.compact(5964575), '6M');
      expect(AppNum.compact(5964575, floor: true), '5.9M');
      expect(AppNum.compact(999999, floor: true), '999.9K');
      expect(AppNum.compact(999950, floor: true), '999.9K', reason: 'no carry into 1M');
      expect(AppNum.compact(1000000, floor: true), '1M');
      expect(AppNum.compact(-1250000, floor: true), '-1.2M');
      expect(AppNum.adaptive(999999.99, maxFractionDigits: 2, floor: true), '999.9K');
      expect(AppNum.adaptive(99999.99, maxFractionDigits: 2, floor: true), '99,999.99');
      expect(AppNum.adaptive(5964575, floor: true), '5.9M');
      expect(AppNum.adaptive(5964575), '6M');
    });
    test('arabic: digits stay western by default, suffix stays latin, isolate keeps order', () {
      expect(AppNum.adaptive(1500000), '1.5M');
      expect(AppNum.adaptive(1500000, isolate: true), '\u20661.5M\u2069');
      expect(AppNum.adaptive(1250, isolate: true), '\u20661,250\u2069');
    });
    test('arabic digits pass through adaptive, both to the full form and to the short one', () {
      expect(AppNum.adaptive(1250, arabicDigits: true), '١٬٢٥٠');
      expect(AppNum.adaptive(1500000, arabicDigits: true), '١٫٥M');
      expect(AppNum.adaptive(1500000, arabicDigits: true), AppNum.compact(1500000, arabicDigits: true));
    });
    test('the biggest unit has no bigger one to carry into: int64 max and 999Q+ stay in Q', () {
      expect(AppNum.compact(9223372036854775807), '9223.4Q');
      expect(AppNum.adaptive(9223372036854775807), '9223.4Q');
      expect(AppNum.compact(999999999999999999), '1000Q');
      expect(AppNum.compact(-9223372036854775807), '-9223.4Q');
    });
    testWidgets('AppNumText passes arabicDigits to adaptive and to compact', (tester) async {
      await tester.pumpWidget(const Directionality(
        textDirection: TextDirection.rtl,
        child: Column(children: [
          AppNumText(1500000, adaptive: true, arabicDigits: true),
          AppNumText(1250, adaptive: true, arabicDigits: true),
          AppNumText(1500000, compact: true, arabicDigits: true),
          AppNumText(1250, arabicDigits: true),
        ]),
      ));
      expect(find.text('١٫٥M'), findsNWidgets(2));
      expect(find.text('١٬٢٥٠'), findsNWidgets(2));
    });
    testWidgets('AppNumText adaptive in RTL keeps the figure left-to-right', (tester) async {
      await tester.pumpWidget(const Directionality(
        textDirection: TextDirection.rtl,
        child: Column(children: [
          AppNumText(1000986508, adaptive: true),
          AppNumText(1250, adaptive: true),
          AppNumText(12500, adaptive: true, tight: true),
        ]),
      ));
      expect(find.text('1B'), findsOneWidget);
      expect(find.text('1,250'), findsOneWidget);
      expect(find.text('12.5K'), findsOneWidget);
      expect(tester.widget<Text>(find.text('1B')).textDirection, TextDirection.ltr);
    });
  });

  group('full', () {
    test('grouping is exact at 100 billion and 9e15', () {
      expect(AppNum.full(_hundredBillion), '100,000,000,000');
      expect(AppNum.full(_nineE15), '9,000,000,000,000,000');
      expect(AppNum.full('9007199254740993'), '9,007,199,254,740,993');
      expect(AppNum.full(-_hundredBillion), '-100,000,000,000');
      expect(AppNum.full(999), '999');
      expect(AppNum.full(0), '0');
    });
    test('fractions', () {
      expect(AppNum.full('1234.5678'), '1,234');
      expect(AppNum.full('1234.5678', maxFractionDigits: 2), '1,234.56');
      expect(AppNum.full('1234.50', maxFractionDigits: 2), '1,234.5');
      expect(AppNum.full(-0.4), '0');
    });
    test('arabic digits', () {
      expect(AppNum.full(1234567, arabicDigits: true), '١٬٢٣٤٬٥٦٧');
    });
  });

  group('AppNumText', () {
    for (final compact in [false, true]) {
      testWidgets('9e15 in a 80px box does not overflow (compact: $compact)', (tester) async {
        await tester.pumpWidget(
          Directionality(
            textDirection: TextDirection.rtl,
            child: Center(
              child: SizedBox(
                width: 80,
                child: Row(children: [
                  const Icon(IconData(0xe000), size: 20),
                  Expanded(child: AppNumText(_nineE15, compact: compact, style: const TextStyle(fontSize: 18))),
                ]),
              ),
            ),
          ),
        );
        expect(tester.takeException(), isNull);
        // Whatever its length, the painted figure fits the 60px it gets.
        final box = tester.renderObject<RenderBox>(find.byType(Text));
        final painted = box.size.width * box.getTransformTo(null).entry(0, 0);
        expect(painted, lessThanOrEqualTo(60.01));
        // ...and it is the whole figure, not a clipped one.
        final shown = compact ? '9Q' : '9,000,000,000,000,000';
        final natural = (TextPainter(
          text: TextSpan(text: shown, style: const TextStyle(fontSize: 18)),
          textDirection: TextDirection.ltr,
        )..layout())
            .width;
        expect(box.size.width, closeTo(natural, 0.5));
        expect(find.text(compact ? '9Q' : '9,000,000,000,000,000'), findsOneWidget);
      });
    }
  });
}
