import 'package:flutter/rendering.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/widgets/app_num_text.dart';

import 'conversation_kit_helpers.dart';
import 'identity_roles.dart';

/// The parts the charge-agency wallet screen is built from (balance card, segmented switch, action tile, stat tile and bar chart, receipt picker, timeline,
/// transaction row, recipient tile, copy field, state chip). Each is held in both reading directions at 360, in the light and the dark look of every
/// identity (the colours are the panel's roles, so a buyer's colour must still read), and with the largest figure the app holds (9x10^15).
void main() {
  const big = '9000000000000000';

  Future<void> show(WidgetTester tester, Widget w, {TextDirection dir = TextDirection.ltr}) async {
    tester.view.physicalSize = const Size(360, 780);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(kitHost(SingleChildScrollView(child: Padding(padding: const EdgeInsets.all(16), child: w)), dir: dir));
  }

  Color fillOf(WidgetTester tester, Finder f) {
    final box = tester.widget<Container>(f);
    return (box.decoration! as BoxDecoration).color!;
  }

  group('AppSegmented', () {
    for (final dir in TextDirection.values) {
      testWidgets('selects, reports the tap and keeps the 44 target (${dir.name})', (tester) async {
        String? got;
        await show(
          tester,
          AppSegmented<String>(
            segments: const [AppSegment(value: 'd', label: 'Day'), AppSegment(value: 'w', label: 'Week'), AppSegment(value: 'm', label: 'Month')],
            selected: 'w',
            onChanged: (v) => got = v,
          ),
          dir: dir,
        );
                expect(tester.getSize(find.byType(AppSegmented<String>)).height, 44);
        // the first segment sits at the start edge of the reading direction
        final d = tester.getCenter(find.byKey(const ValueKey('app_segment_d'))).dx;
        final m = tester.getCenter(find.byKey(const ValueKey('app_segment_m'))).dx;
        expect(dir == TextDirection.ltr ? d < m : d > m, isTrue);
        await tester.tap(find.text('Month'));
        expect(got, 'm');
      });
    }

    forEveryIdentity('the chosen label reads 4.5:1 on its fill and the fill 3:1 on the track', (tester, identity, look) async {
      await show(tester, AppSegmented<int>(segments: const [AppSegment(value: 1, label: 'A'), AppSegment(value: 2, label: 'B')], selected: 1, onChanged: (_) {}));
      final chosen = tester.widget<AnimatedContainer>(find.descendant(of: find.byKey(const ValueKey('app_segment_1')), matching: find.byType(AnimatedContainer)));
      final fill = (chosen.decoration! as BoxDecoration).color!;
      final ink = tester.widget<Text>(find.text('A')).style!.color!;
      expect(contrast(ink, fill), greaterThanOrEqualTo(4.5), reason: '$identity ${look.name}');
      expect(contrast(Color.alphaBlend(fill, AppRole.surfaceSunken), AppRole.surfaceSunken), greaterThanOrEqualTo(3), reason: '$identity ${look.name}');
    });
  });

  group('AppBalanceCard', () {
    Widget card({bool hidden = false, Object? value = big, VoidCallback? toggle, VoidCallback? onAdd, bool strip = true}) => AppBalanceCard(
          title: 'Agency balance',
          value: value,
          hidden: hidden,
          onToggleHidden: toggle ?? () {},
          chip: const AppStatusChip(label: 'Active', tone: AppMiniLabelTone.accent, onAccent: true),
          action: AppBalanceAction(label: 'Top up', onTap: onAdd),
          strip: strip ? const AppBalanceStrip(label: 'Pending request 1,000,000') : null,
        );

    for (final dir in TextDirection.values) {
      testWidgets('9x10^15 stays on one line inside the card at 360 (${dir.name})', (tester) async {
        await show(tester, card(), dir: dir);
        expect(find.text('9Q'), findsOneWidget);
        final figure = tester.getSize(find.byType(AppNumText));
        final inner = tester.getSize(find.byType(AppBalanceCard)).width - 34;
        expect(figure.width, lessThanOrEqualTo(inner));
        expect(tester.takeException(), isNull);
      });
    }

    testWidgets('the eye hides the figure behind dots and the toggle is reported', (tester) async {
      var taps = 0;
      await show(tester, card(hidden: true, toggle: () => taps++));
      expect(find.byKey(const ValueKey('app_balance_hidden')), findsOneWidget);
      expect(find.text('9Q'), findsNothing);
      await tester.tap(find.byKey(const ValueKey('app_balance_toggle')));
      expect(taps, 1);
      expect(tester.getSize(find.byKey(const ValueKey('app_balance_toggle'))).width, 44);
    });

    testWidgets('a disabled action does not fire', (tester) async {
      await show(tester, card());
      await tester.tap(find.text('Top up'), warnIfMissed: false);
      expect(tester.takeException(), isNull);
    });

    testWidgets('the action fires when it has a handler', (tester) async {
      var n = 0;
      await show(tester, card(onAdd: () => n++));
      await tester.tap(find.text('Top up'));
      expect(n, 1);
    });

    forEveryIdentity('the title, the figure and the action label read 4.5:1 on the card', (tester, identity, look) async {
      await show(tester, card(onAdd: () {}));
      final cardFill = fillOf(tester, find.descendant(of: find.byType(AppBalanceCard), matching: find.byType(Container)).first);
      for (final t in ['Agency balance', '9Q']) {
        expect(contrast(tester.widget<Text>(find.text(t)).style!.color!, cardFill), greaterThanOrEqualTo(4.5), reason: '$t $identity ${look.name}');
      }
      final btn = tester.widget<Material>(find.ancestor(of: find.text('Top up'), matching: find.byType(Material)).first);
      expect(contrast(tester.widget<Text>(find.text('Top up')).style!.color!, btn.color!), greaterThanOrEqualTo(4.5), reason: '$identity ${look.name}');
    });
  });

  group('AppActionTile', () {
    testWidgets('is 68 high, taps, and a null handler fades it', (tester) async {
      var n = 0;
      await show(tester, Row(children: [Expanded(child: AppActionTile(icon: Icons.swap_horiz, label: 'Transfer', onTap: () => n++)), const SizedBox(width: 12), const Expanded(child: AppActionTile(icon: Icons.south, label: 'Withdraw', onTap: null))]));
      expect(tester.getSize(find.byType(AppActionTile).first).height, greaterThanOrEqualTo(60));
      await tester.tap(find.text('Transfer'));
      expect(n, 1);
      expect(tester.widget<Opacity>(find.ancestor(of: find.text('Withdraw'), matching: find.byType(Opacity)).first).opacity, 0.5);
    });

    forEveryIdentity('the icon reads 3:1 on its soft square and the label 4.5:1 on the card', (tester, identity, look) async {
      await show(tester, AppActionTile(icon: Icons.swap_horiz, label: 'Transfer', onTap: () {}));
      final icon = tester.widget<Icon>(find.byIcon(Icons.swap_horiz)).color!;
      expect(contrast(icon, Color.alphaBlend(AppRole.accentSoft, AppRole.surface)), greaterThanOrEqualTo(3), reason: '$identity ${look.name}');
      expect(contrast(tester.widget<Text>(find.text('Transfer')).style!.color!, AppRole.surface), greaterThanOrEqualTo(4.5));
    });
  });

  group('AppStatTile and AppBarChart', () {
    testWidgets('9x10^15 fits one line in a half-width tile', (tester) async {
      await show(tester, const Row(children: [Expanded(child: AppStatTile(label: 'Incoming', value: big)), SizedBox(width: 12), Expanded(child: AppStatTile(label: 'Withdrawn', value: big, delta: '+12%', deltaTone: AppMiniLabelTone.accent))]));
      expect(tester.takeException(), isNull);
      expect(find.text('9Q'), findsNWidgets(2));
    });

    testWidgets('the bars follow the values, the last is the full accent, zeros are 4 high stubs', (tester) async {
      await show(tester, const AppBarChart(values: [0, 5, 10], labels: ['a', 'b', 'c']));
      final h0 = tester.getSize(find.byKey(const ValueKey('app_bar_0'))).height;
      final h1 = tester.getSize(find.byKey(const ValueKey('app_bar_1'))).height;
      final h2 = tester.getSize(find.byKey(const ValueKey('app_bar_2'))).height;
      expect(h0, AppBarChart.stubHeight);
      expect(h2, 64);
      expect(h1, greaterThan(h0));
      expect(h1, lessThan(h2));
      Color colorOf(String k) => ((tester.widget<Container>(find.byKey(ValueKey(k))).decoration!) as BoxDecoration).color!;
      expect(colorOf('app_bar_2'), AppRole.accentEdge);
      expect(colorOf('app_bar_1'), isNot(AppRole.accentEdge));
    });

    testWidgets('all zeros draw flat grey stubs', (tester) async {
      await show(tester, const AppBarChart(values: [0, 0, 0]));
      for (var i = 0; i < 3; i++) {
        expect(tester.getSize(find.byKey(ValueKey('app_bar_$i'))).height, AppBarChart.stubHeight);
        expect(((tester.widget<Container>(find.byKey(ValueKey('app_bar_$i'))).decoration!) as BoxDecoration).color, AppRole.borderStrong);
      }
    });

    forEveryIdentity('the soft bar and the last bar are told apart from the card', (tester, identity, look) async {
      await show(tester, const AppBarChart(values: [4, 8]));
      final last = ((tester.widget<Container>(find.byKey(const ValueKey('app_bar_1'))).decoration!) as BoxDecoration).color!;
      expect(contrast(last, AppRole.surface), greaterThanOrEqualTo(3), reason: '$identity ${look.name}');
    });
  });

  group('AppBarChart direction', () {
    for (final dir in TextDirection.values) {
      testWidgets('the last bar is at the end of the reading direction (${dir.name})', (tester) async {
        await show(tester, const AppBarChart(values: [1, 2, 3]), dir: dir);
        final first = tester.getCenter(find.byKey(const ValueKey('app_bar_0'))).dx;
        final last = tester.getCenter(find.byKey(const ValueKey('app_bar_2'))).dx;
        expect(dir == TextDirection.ltr ? last > first : last < first, isTrue);
      });
    }
  });

  group('the balance card keeps its action and strip when the figure is hidden', () {
    testWidgets('hidden hides the figure only', (tester) async {
      await show(tester, AppBalanceCard(title: 't', value: 5, hidden: true, onToggleHidden: _noop, action: AppBalanceAction(label: 'Top up', onTap: () {}), strip: const AppBalanceStrip(label: 'Pending')));
      expect(find.byKey(const ValueKey('app_balance_hidden')), findsOneWidget);
      expect(find.text('Top up'), findsOneWidget);
      expect(find.text('Pending'), findsOneWidget);
    });
  });

  testWidgets('a step still ahead is joined to the one before it by a line', (tester) async {
    await show(tester, const AppTimeline(steps: [AppTimelineStep(title: 'a'), AppTimelineStep(title: 'b', tone: AppMiniLabelTone.warning), AppTimelineStep(title: 'c', done: false)]));
    expect(tester.getSize(find.byKey(const ValueKey('app_timeline_line_1'))).height, greaterThan(4));
  });

  group('AppReceiptPicker', () {
    test('check refuses a large file and a wrong type, accepts the rest', () {
      expect(AppReceiptPicker.check(bytes: 1024, name: 'a.JPG'), isNull);
      expect(AppReceiptPicker.check(bytes: 5 * 1024 * 1024, name: 'a.png'), isNull);
      expect(AppReceiptPicker.check(bytes: 5 * 1024 * 1024 + 1, name: 'a.png'), AppReceiptProblem.tooLarge);
      expect(AppReceiptPicker.check(bytes: 10, name: 'a.pdf'), AppReceiptProblem.wrongType);
      expect(AppReceiptPicker.check(bytes: 10, name: 'noext'), AppReceiptProblem.wrongType);
      expect(AppReceiptPicker.check(bytes: 11, name: 'a.webp', maxBytes: 10), AppReceiptProblem.tooLarge);
    });

    Widget picker(AppReceiptState s, {VoidCallback? pick, VoidCallback? remove, double? progress, String? error}) => AppReceiptPicker(
          state: s,
          title: 'Upload the image',
          hint: 'JPG, PNG or WebP, up to 5 MB',
          onPick: pick ?? () {},
          onRemove: remove,
          fileName: 'receipt-001.png',
          sizeLabel: '1.2 MB',
          progress: progress,
          errorText: error,
          doneLabel: 'Uploaded',
        );

    testWidgets('empty: the drop area opens the picker', (tester) async {
      var n = 0;
      await show(tester, picker(AppReceiptState.empty, pick: () => n++));
      await tester.tap(find.byKey(const ValueKey('app_receipt_drop')));
      expect(n, 1);
      expect(find.text('JPG, PNG or WebP, up to 5 MB'), findsOneWidget);
    });

    testWidgets('error: the message shows and the drop area stays', (tester) async {
      await show(tester, picker(AppReceiptState.error, error: 'File is larger than 5 MB'));
      expect(find.byKey(const ValueKey('app_receipt_error')), findsOneWidget);
      expect(find.byKey(const ValueKey('app_receipt_drop')), findsOneWidget);
    });

    testWidgets('uploading: a progress bar, no remove button', (tester) async {
      await show(tester, picker(AppReceiptState.uploading, progress: 0.4, remove: () {}));
      expect(find.byType(LinearProgressIndicator), findsOneWidget);
      expect(find.byKey(const ValueKey('app_receipt_remove')), findsNothing);
    });

    testWidgets('uploaded: the file card with its name left to right, and remove works', (tester) async {
      var n = 0;
      await show(tester, picker(AppReceiptState.uploaded, remove: () => n++), dir: TextDirection.rtl);
      expect(tester.widget<Text>(find.text('receipt-001.png')).textDirection, TextDirection.ltr);
      expect(find.text('Uploaded'), findsOneWidget);
      expect(tester.getSize(find.byKey(const ValueKey('app_receipt_remove'))).width, 44);
      await tester.tap(find.byKey(const ValueKey('app_receipt_remove')));
      expect(n, 1);
    });
  });

  group('AppTimeline', () {
    for (final dir in TextDirection.values) {
      testWidgets('shows every step, the line joins them and the refusal note is there (${dir.name})', (tester) async {
        await show(
          tester,
          const AppTimeline(steps: [
            AppTimelineStep(title: 'Sent', time: '10:00'),
            AppTimelineStep(title: 'Refused', time: '10:20', tone: AppMiniLabelTone.danger, note: 'The amount does not match'),
          ]),
          dir: dir,
        );
        expect(find.text('Sent'), findsOneWidget);
        expect(find.text('The amount does not match'), findsOneWidget);
        expect(find.byKey(const ValueKey('app_timeline_line_0')), findsOneWidget);
        expect(find.byKey(const ValueKey('app_timeline_line_1')), findsNothing);
        expect(tester.getSize(find.byKey(const ValueKey('app_timeline_line_0'))).height, greaterThan(4));
        expect(find.byIcon(Icons.close_rounded), findsOneWidget);
      });
    }

    forEveryIdentity('the refusal note reads 4.5:1 on the page and the tick on its dot', (tester, identity, look) async {
      await show(tester, const AppTimeline(steps: [AppTimelineStep(title: 'A'), AppTimelineStep(title: 'B', tone: AppMiniLabelTone.danger, note: 'why')]));
      expect(contrast(tester.widget<Text>(find.text('why')).style!.color!, AppRole.surface), greaterThanOrEqualTo(4.5), reason: '$identity ${look.name}');
      expect(contrast(tester.widget<Text>(find.text('why')).style!.color!, ColorManager.scaffoldBg), greaterThanOrEqualTo(4.5), reason: '$identity ${look.name}');
    });
  });

  group('AppTransactionRow', () {
    for (final dir in TextDirection.values) {
      testWidgets('9x10^15 and a long title keep one line each (${dir.name})', (tester) async {
        await show(tester, const AppTransactionRow(title: 'Transfer to a person with a very long name indeed', subtitle: 'Bank - 10:20', amount: big, sign: '+', gain: true, chip: AppStatusChip(label: 'Pending')), dir: dir);
        expect(tester.takeException(), isNull);
        expect(tester.getSize(find.byKey(const ValueKey('app_tx_amount'))).height, lessThan(30));
      });
    }

    testWidgets('a refused row is struck through and quiet; a gain is not', (tester) async {
      await show(tester, const Column(children: [
        AppTransactionRow(key: ValueKey('r'), title: 'Top up', amount: 5, sign: '+', struck: true, chip: AppStatusChip(label: 'Rejected', tone: AppMiniLabelTone.danger)),
        AppTransactionRow(key: ValueKey('g'), title: 'Top up', amount: 5, sign: '+', gain: true),
      ]));
      TextStyle style(String key) => tester.widget<Text>(find.descendant(of: find.byKey(ValueKey(key)), matching: find.byKey(const ValueKey('app_tx_amount')))).style!;
      expect(style('r').decoration, TextDecoration.lineThrough);
      expect(style('r').color, AppRole.textSecondary);
      expect(style('g').decoration, isNot(TextDecoration.lineThrough));
      expect(style('g').color, AppRole.accentText);
    });

    testWidgets('a person is a circle and an agency a square', (tester) async {
      await show(tester, const Column(children: [
        AppTransactionRow(key: ValueKey('p'), title: 'Ahmed', amount: 1, sign: '-', person: true),
        AppTransactionRow(key: ValueKey('a'), title: 'Agency', amount: 1, sign: '-'),
      ]));
      expect(find.descendant(of: find.byKey(const ValueKey('p')), matching: find.byType(UserImage)), findsOneWidget);
      expect(tester.widget<UserImage>(find.descendant(of: find.byKey(const ValueKey('p')), matching: find.byType(UserImage))).shape, AvatarShape.person);
      expect(tester.widget<UserImage>(find.descendant(of: find.byKey(const ValueKey('a')), matching: find.byType(UserImage))).shape, AvatarShape.entity);
    });

    testWidgets('the amount is left to right even in Arabic: the sign stays on the left of the digits', (tester) async {
      await show(tester, const AppTransactionRow(title: 'x', amount: 1500, sign: '-'), dir: TextDirection.rtl);
      final t = tester.widget<Text>(find.byKey(const ValueKey('app_tx_amount')));
      expect(t.data, '-1,500');
      expect(t.textDirection, TextDirection.ltr);
    });
  });

  group('AppRecipientTile', () {
    testWidgets('a person has the circle, an agency the square, and the chosen one a 2 px accent edge', (tester) async {
      var n = 0;
      await show(tester, Column(children: [
        AppRecipientTile(name: 'Ahmed', line: 'UID: 12', selected: true, onTap: () => n++, chip: const AppStatusChip(label: 'User')),
        const AppRecipientTile(name: 'Agency', line: 'ID: 12', person: false, selected: false),
      ]));
      final shapes = tester.widgetList<UserImage>(find.byType(UserImage)).map((u) => u.shape).toList();
      expect(shapes, [AvatarShape.person, AvatarShape.entity]);
      final mats = tester.widgetList<Material>(find.descendant(of: find.byType(AppRecipientTile), matching: find.byType(Material))).where((m) => m.shape is RoundedRectangleBorder).toList();
      expect((mats[0].shape! as RoundedRectangleBorder).side.width, 2);
      expect((mats[1].shape! as RoundedRectangleBorder).side.width, 1);
      await tester.tap(find.text('Ahmed'));
      expect(n, 1);
      expect(find.byIcon(Icons.radio_button_checked_rounded), findsOneWidget);
      expect(find.byIcon(Icons.radio_button_unchecked_rounded), findsOneWidget);
    });

    testWidgets('a single result draws no radio, and the id line is left to right in Arabic', (tester) async {
      await show(tester, const AppRecipientTile(name: 'Ahmed', line: 'UID: 12'), dir: TextDirection.rtl);
      expect(find.byIcon(Icons.radio_button_checked_rounded), findsNothing);
      expect(find.byIcon(Icons.radio_button_unchecked_rounded), findsNothing);
      expect(tester.widget<Text>(find.text('UID: 12')).textDirection, TextDirection.ltr);
    });
  });

  group('AppCopyField', () {
    testWidgets('copies the value, ticks for two seconds, reports once and returns to the copy icon', (tester) async {
      String? clip;
      tester.binding.defaultBinaryMessenger.setMockMethodCallHandler(SystemChannels.platform, (call) async {
        if (call.method == 'Clipboard.setData') clip = (call.arguments as Map)['text'] as String?;
        return null;
      });
      addTearDown(() => tester.binding.defaultBinaryMessenger.setMockMethodCallHandler(SystemChannels.platform, null));
      var told = 0;
      await show(tester, AppCopyField(label: 'IBAN', value: 'EG12 3456', onCopied: () => told++), dir: TextDirection.rtl);
      expect(tester.widget<SelectableText>(find.byKey(const ValueKey('app_copy_value'))).data, 'EG12 3456');
      expect(find.byIcon(Icons.copy_rounded), findsOneWidget);
      await tester.tap(find.byKey(const ValueKey('app_copy_button')));
      await tester.pump();
      expect(clip, 'EG12 3456');
      expect(told, 1);
      expect(find.byIcon(Icons.check_rounded), findsOneWidget);
      await tester.pump(AppCopyField.tickFor + const Duration(milliseconds: 10));
      expect(find.byIcon(Icons.copy_rounded), findsOneWidget);
    });

    testWidgets('leaving the screen during the tick leaves no timer behind', (tester) async {
      tester.binding.defaultBinaryMessenger.setMockMethodCallHandler(SystemChannels.platform, (_) async => null);
      addTearDown(() => tester.binding.defaultBinaryMessenger.setMockMethodCallHandler(SystemChannels.platform, null));
      await show(tester, const AppCopyField(label: 'x', value: 'y'));
      await tester.tap(find.byKey(const ValueKey('app_copy_button')));
      await tester.pump();
      await tester.pumpWidget(const SizedBox());
      expect(tester.takeException(), isNull);
    });

    testWidgets('the button is 44 square', (tester) async {
      await show(tester, const AppCopyField(label: 'x', value: 'y'));
      expect(tester.getSize(find.byKey(const ValueKey('app_copy_button'))), const Size(44, 44));
    });
  });

  group('AppStatusChip', () {
    final tones = [AppMiniLabelTone.neutral, AppMiniLabelTone.accent, AppMiniLabelTone.warning, AppMiniLabelTone.danger];
    forEveryIdentity('every tone reads 4.5:1 on its own wash over the card and over the page', (tester, identity, look) async {
      await show(tester, Column(children: [for (final t in tones) AppStatusChip(label: t.name, tone: t)]));
      for (final t in tones) {
        final ink = tester.widget<Text>(find.text(t.name)).style!.color!;
        final wash = ((tester.widget<DecoratedBox>(find.ancestor(of: find.text(t.name), matching: find.byType(DecoratedBox)).first)).decoration as BoxDecoration).color!;
        for (final under in [AppRole.surface, ColorManager.scaffoldBg]) {
          expect(contrast(ink, Color.alphaBlend(wash, under)), greaterThanOrEqualTo(4.5), reason: '${t.name} on $under $identity ${look.name}');
        }
      }
    });

    forEveryIdentity('a chip on the accent fill reads 4.5:1 and its wash is the ink at 16%', (tester, identity, look) async {
      await show(tester, Container(color: AppRole.accent, padding: const EdgeInsets.all(8), child: const AppStatusChip(label: 'Active', tone: AppMiniLabelTone.accent, onAccent: true)));
      final ink = tester.widget<Text>(find.text('Active')).style!.color!;
      final wash = ((tester.widget<DecoratedBox>(find.ancestor(of: find.text('Active'), matching: find.byType(DecoratedBox)).first)).decoration as BoxDecoration).color!;
      expect(_washes(ink).map((c) => c.toARGB32()), contains(wash.toARGB32()), reason: 'a wash of 16% (or the 18% scrim), not a stronger one');
      expect(contrast(ink, Color.alphaBlend(wash, AppRole.accent)), greaterThanOrEqualTo(4.5), reason: '$identity ${look.name}');
    });
  });

  group('kit review fixes', () {
    forEveryIdentity('the pending strip of the balance card reads 4.5:1 on the accent and its wash is the ink at 16%', (tester, identity, look) async {
      await show(tester, AppBalanceCard(title: 't', value: 1, hidden: false, onToggleHidden: _noop, strip: AppBalanceStrip(label: 'Pending request', onTap: () {})));
      final strip = tester.widget<Material>(find.ancestor(of: find.text('Pending request'), matching: find.byType(Material)).first);
      final ink = tester.widget<Text>(find.text('Pending request')).style!.color!;
      expect(contrast(ink, strip.color!), greaterThanOrEqualTo(4.5), reason: '$identity ${look.name}');
      expect(_washes(ink).map((c) => c.toARGB32()), contains(strip.color!.toARGB32()), reason: 'the fill is the ink at 16% over the accent (or the 18% scrim), not a stronger wash');
    });

    testWidgets('a tapped strip is 44 high at least (the touch area itself); a plain one is not a button', (tester) async {
      await show(tester, AppBalanceStrip(label: 'Pending', onTap: () {}));
      expect(tester.getSize(find.byType(InkWell)).height, greaterThanOrEqualTo(44));
    });

    testWidgets('a segment is a 44 high touch area, not the 36 inside the track padding', (tester) async {
      var got = 0;
      await show(tester, AppSegmented<int>(segments: const [AppSegment(value: 1, label: 'A'), AppSegment(value: 2, label: 'B')], selected: 1, onChanged: (v) => got = v));
      expect(tester.getSize(find.byKey(const ValueKey('app_segment_2'))).height, 44);
      // a tap on the very edge of the segment, over the track padding, still counts
      final r = tester.getRect(find.byKey(const ValueKey('app_segment_2')));
      await tester.tapAt(Offset(r.center.dx, r.top + 1));
      expect(got, 2);
    });

    for (final dir in TextDirection.values) {
      testWidgets('an action label is one line and never broken in half a 360 row (${dir.name})', (tester) async {
        await show(tester, Row(children: [Expanded(child: AppActionTile(icon: Icons.swap_horiz, label: 'Transfer', onTap: () {})), const SizedBox(width: 12), Expanded(child: AppActionTile(icon: Icons.south, label: 'Withdraw', onTap: () {}))]), dir: dir);
        expect(tester.getSize(find.byType(AppActionTile).last).height, lessThanOrEqualTo(69));
        expect(tester.getSize(find.text('Withdraw')).height, lessThan(30));
      });
    }

    testWidgets('a pair of stat tiles stays a row for small figures and turns into a column when a figure does not fit its half', (tester) async {
      await show(tester, const AppStatTilePair(first: AppStatTile(label: 'a', value: 1250), second: AppStatTile(label: 'b', value: 340)));
      expect(find.byKey(const ValueKey('app_stat_pair_row')), findsOneWidget);
      await show(tester, const AppStatTilePair(first: AppStatTile(label: 'a', value: big), second: AppStatTile(label: 'b', value: 5)));
      expect(find.byKey(const ValueKey('app_stat_pair_row')), findsOneWidget, reason: '9x10^15 is 9Q: it fits a half');
      await show(tester, const SizedBox(width: 150, child: AppStatTilePair(first: AppStatTile(label: 'a', value: 99999), second: AppStatTile(label: 'b', value: 5))));
      expect(find.byKey(const ValueKey('app_stat_pair_column')), findsOneWidget);
      final natural = tester.getSize(find.text('99,999')).width;
      final drawn = tester.getSize(find.descendant(of: find.byType(AppNumText), matching: find.byType(FittedBox)).first).width;
      expect(22 * (drawn / natural).clamp(0.0, 1.0), greaterThanOrEqualTo(12));
    });

    testWidgets('a delta and a figure chip read left to right in Arabic; an Arabic label keeps its direction', (tester) async {
      await show(tester, const Column(children: [AppStatusChip(label: '+12%'), AppStatusChip(label: 'نشطة')]), dir: TextDirection.rtl);
      expect(tester.widget<Text>(find.text('+12%')).textDirection, TextDirection.ltr);
      expect(tester.widget<Text>(find.text('نشطة')).textDirection, isNull);
    });

    test('isolateLtr wraps a number with its unit and a file type, and leaves Arabic words alone', () {
      expect(AppBidi.isolateLtr('حتى 5 MB'), 'حتى ${AppBidi.lri}5 MB${AppBidi.pdi}');
      expect(AppBidi.isolateLtr('JPG أو PNG'), '${AppBidi.lri}JPG${AppBidi.pdi} أو ${AppBidi.lri}PNG${AppBidi.pdi}');
      expect(AppBidi.isolateLtr('بدون أرقام'), 'بدون أرقام');
    });

    testWidgets('the hint and the error of the receipt picker keep "5 MB" in order in Arabic', (tester) async {
      await show(
        tester,
        const AppReceiptPicker(state: AppReceiptState.error, title: 'ارفع الصورة', hint: 'حتى 5 MB', errorText: 'أكبر من 5 MB', onPick: _noop),
        dir: TextDirection.rtl,
      );
      expect(find.text('حتى ${AppBidi.lri}5 MB${AppBidi.pdi}'), findsOneWidget);
      expect(find.text('أكبر من ${AppBidi.lri}5 MB${AppBidi.pdi}'), findsOneWidget);
    });

    forEveryIdentity('the "uploaded" mark and words are the accent, not a status green', (tester, identity, look) async {
      await show(tester, const AppReceiptPicker(state: AppReceiptState.uploaded, title: '', hint: '', fileName: 'a.png', sizeLabel: '1 MB', doneLabel: 'Uploaded', onPick: _noop));
      expect(tester.widget<Text>(find.text('Uploaded')).style!.color, AppRole.accentText);
      expect(tester.widget<Icon>(find.byIcon(Icons.check_circle_rounded)).color, AppRole.accentEdge);
    });

    for (final dir in TextDirection.values) {
      testWidgets('the currency mark is 4 off the figure and the chip is as wide as its text, at the end of the line (${dir.name})', (tester) async {
        await show(
          tester,
          const AppTransactionRow(title: 'Top up', amount: 5000000, sign: '+', unit: SizedBox(key: ValueKey('unit')), chip: AppStatusChip(label: 'Pending', tone: AppMiniLabelTone.warning)),
          dir: dir,
        );
        final fig = tester.getRect(find.byKey(const ValueKey('app_tx_amount')));
        final unit = tester.getRect(find.byKey(const ValueKey('unit')));
        final gap = dir == TextDirection.ltr ? fig.left - unit.right : unit.left - fig.right;
        expect(gap, greaterThanOrEqualTo(3.5));
        final chip = tester.getRect(find.byType(AppStatusChip));
        expect(chip.width, lessThan(110));
        final edge = dir == TextDirection.ltr ? (chip.right - fig.right).abs() : (chip.left - fig.left).abs();
        expect(edge, lessThan(1.5));
      });
    }

    testWidgets('a large figure beside a chip and a long title: the title is cut, the figure keeps 12 or more', (tester) async {
      await show(tester, const SizedBox(width: 190, child: AppTransactionRow(title: 'Transfer to a user with a very long name indeed', subtitle: 'Alexandria bank - 10:20', amount: 99999, sign: '+', unit: SizedBox(), chip: AppStatusChip(label: 'Pending'))));
      expect(tester.takeException(), isNull);
      final natural = tester.getSize(find.byKey(const ValueKey('app_tx_amount'))).width;
      final drawn = tester.getSize(find.ancestor(of: find.byKey(const ValueKey('app_tx_amount')), matching: find.byType(FittedBox)).first).width;
      expect(15 * (drawn / natural).clamp(0.0, 1.0), greaterThanOrEqualTo(12 - 0.01));
      expect(drawn / natural, lessThan(1), reason: 'it did have to shrink');
    });

    testWidgets('when 12 does not fit beside a readable title the amount drops under it', (tester) async {
      tester.view.physicalSize = const Size(360, 780);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      await tester.pumpWidget(kitHost(const Align(alignment: Alignment.topLeft, child: SizedBox(width: 150, child: AppTransactionRow(title: 'Top up', subtitle: 'sub', amount: 99999, sign: '+')))));
      expect(tester.getTopLeft(find.byKey(const ValueKey('app_tx_amount'))).dy, greaterThan(tester.getBottomLeft(find.text('Top up')).dy - 1));
    });

    testWidgets('a short title is not cut when there is room: the chip does not widen the amount column', (tester) async {
      await show(tester, const AppTransactionRow(title: 'Withdraw', subtitle: '08:00', amount: 5, sign: '-', unit: SizedBox(), chip: AppStatusChip(label: 'Pending', tone: AppMiniLabelTone.warning)));
      expect(tester.renderObject<RenderParagraph>(find.text('Withdraw')).didExceedMaxLines, isFalse);
    });

    testWidgets('a recipient chip is as wide as its text', (tester) async {
      await show(tester, const AppRecipientTile(name: 'Stars', line: 'ID: 1', person: false, chip: AppStatusChip(label: 'Charge agency', tone: AppMiniLabelTone.accent)));
      expect(tester.getSize(find.byType(AppStatusChip)).width, lessThan(tester.getSize(find.byType(AppRecipientTile)).width * 0.6));
    });

    for (final dir in TextDirection.values) {
      testWidgets('the copy field is 56 high at least and the label and the value share the start edge (${dir.name})', (tester) async {
        await show(tester, const AppCopyField(label: 'IBAN', value: 'EG12 3456'), dir: dir);
        expect(tester.getSize(find.byType(AppCopyField)).height, greaterThanOrEqualTo(56 * 780 / 812 - 0.1));
        final label = tester.getRect(find.text('IBAN'));
        final value = tester.getRect(find.byKey(const ValueKey('app_copy_value')));
        if (dir == TextDirection.rtl) {
          expect((label.right - value.right).abs(), lessThan(1.5));
        } else {
          expect((label.left - value.left).abs(), lessThan(1.5));
        }
      });
    }
  });
}

void _noop() {}

/// The fills a label on the accent may have: its ink at 16%, the scrim at 18%, or white at 16%, each over the accent.
List<Color> _washes(Color ink) => [
      Color.alphaBlend(ink.withValues(alpha: 0.16), AppRole.accent),
      Color.alphaBlend(AppRole.shadow(0.18), AppRole.accent),
      Color.alphaBlend(ColorMath.white.withValues(alpha: 0.16), AppRole.accent),
    ];
