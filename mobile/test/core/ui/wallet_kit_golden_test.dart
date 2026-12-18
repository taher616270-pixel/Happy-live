// Each part of the wallet kit as a picture at 360 wide: light and dark, left to right and right to left (Arabic), compared pixel for pixel. Fonts are the
// same on every machine (test/support/golden_fonts.dart). Make or renew them with:
//   flutter test test/core/ui/wallet_kit_golden_test.dart --update-goldens
// The colours are the default identity's roles, light and dark.
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

import '../../support/golden_fonts.dart';
import 'identity_roles.dart';

const _big = '9000000000000000';

Widget _unit() => const FittedBox(child: Icon(Icons.monetization_on_rounded, size: 24, color: Color(0xFFE0A800)));

Widget _photo() => const ColoredBox(color: Color(0xFFB0B8C4));

final Map<String, Widget Function(bool ar)> _parts = {
  'segmented': (ar) => AppSegmented<int>(
        segments: [AppSegment(value: 0, label: ar ? 'اليوم' : 'Day'), AppSegment(value: 1, label: ar ? 'الأسبوع' : 'Week'), AppSegment(value: 2, label: ar ? 'الشهر' : 'Month')],
        selected: 1,
        onChanged: (_) {},
      ),
  'balance_card': (ar) => Column(children: [
        AppBalanceCard(
          title: ar ? 'رصيد الوكالة' : 'Agency balance',
          value: 1234567,
          hidden: false,
          onToggleHidden: () {},
          unit: _unit(),
          chip: AppStatusChip(label: ar ? 'نشطة' : 'Active', onAccent: true),
          action: AppBalanceAction(label: ar ? 'شحن الرصيد' : 'Top up', onTap: () {}),
          strip: AppBalanceStrip(label: ar ? 'طلب شحن قيد المراجعة · 1,000,000' : 'Top-up under review · 1,000,000', onTap: () {}),
        ),
        const SizedBox(height: 12),
        AppBalanceCard(title: ar ? 'رصيد الوكالة' : 'Agency balance', value: _big, hidden: false, onToggleHidden: () {}, unit: _unit(), action: AppBalanceAction(label: ar ? 'شحن الرصيد' : 'Top up', onTap: null)),
        const SizedBox(height: 12),
        AppBalanceCard(
          title: ar ? 'رصيد الوكالة' : 'Agency balance',
          value: 1,
          hidden: true,
          onToggleHidden: () {},
          action: AppBalanceAction(label: ar ? 'شحن الرصيد' : 'Top up', onTap: () {}),
          strip: AppBalanceStrip(label: ar ? 'طلب شحن قيد المراجعة · 1,000,000' : 'Top-up under review · 1,000,000', onTap: () {}),
        ),
      ]),
  'action_tile': (ar) => Row(children: [
        Expanded(child: AppActionTile(icon: Icons.swap_horiz_rounded, label: ar ? 'تحويل' : 'Transfer', onTap: () {})),
        const SizedBox(width: 12),
        Expanded(child: AppActionTile(icon: Icons.south_rounded, label: ar ? 'سحب' : 'Withdraw', onTap: () {})),
      ]),
  'stat_tile': (ar) => Column(children: [
        AppStatTile(
          label: ar ? 'كوينز اتحوّلت' : 'Coins moved',
          value: 22500000,
          unit: _unit(),
          delta: '+12%',
          deltaTone: AppMiniLabelTone.accent,
          child: AppBarChart(values: const [3, 5, 2, 8, 6, 4, 9], labels: ar ? const ['س', 'ح', 'ن', 'ث', 'ر', 'خ', 'ج'] : const ['M', 'T', 'W', 'T', 'F', 'S', 'S']),
        ),
        const SizedBox(height: 12),
        AppStatTilePair(
          first: AppStatTile(label: ar ? 'شحن داخل' : 'Incoming', value: _big, unit: _unit()),
          second: AppStatTile(label: ar ? 'المسحوب' : 'Withdrawn', value: 0),
        ),
        const SizedBox(height: 12),
        const AppStatTile(label: 'Empty', value: 0, child: AppBarChart(values: [0, 0, 0, 0, 0, 0, 0])),
      ]),
  'stat_tile_pair_small': (ar) => AppStatTilePair(
        first: AppStatTile(label: ar ? 'شحن داخل' : 'Incoming', value: 1250000, unit: _unit(), delta: '+12%', deltaTone: AppMiniLabelTone.accent),
        second: AppStatTile(label: ar ? 'المسحوب' : 'Withdrawn', value: 340000, unit: _unit()),
      ),
  'stat_tile_pair_big': (ar) => AppStatTilePair(
        first: AppStatTile(label: ar ? 'شحن داخل' : 'Incoming', value: _big, unit: _unit(), delta: '-3%', deltaTone: AppMiniLabelTone.danger),
        second: AppStatTile(label: ar ? 'المسحوب' : 'Withdrawn', value: _big, unit: _unit()),
      ),
  'transaction_row_big': (ar) => AppCard(
        child: Column(children: [
          AppTransactionRow(title: ar ? 'تحويل إلى مستخدم باسم طويل جدًا جدًا' : 'Transfer to a user with a very long name', subtitle: ar ? 'بنك الإسكندرية · 10:20' : 'Alexandria bank - 10:20', amount: _big, sign: '+', gain: true, unit: _unit(), leading: _photo(), chip: AppStatusChip(label: ar ? 'معلّق' : 'Pending', tone: AppMiniLabelTone.warning)),
          const AppDivider(),
          AppTransactionRow(title: ar ? 'سحب' : 'Withdraw', amount: _big, sign: '-', unit: _unit(), person: true),
        ]),
      ),
  'receipt_picker': (ar) => Column(children: [
        AppReceiptPicker(state: AppReceiptState.empty, title: ar ? 'ارفع صورة التحويل' : 'Upload the transfer image', hint: ar ? 'JPG أو PNG أو WebP، حتى 5 MB' : 'JPG, PNG or WebP, up to 5 MB', onPick: () {}),
        const SizedBox(height: 12),
        AppReceiptPicker(state: AppReceiptState.error, title: ar ? 'ارفع صورة التحويل' : 'Upload the transfer image', hint: 'JPG, PNG, WebP', errorText: ar ? 'حجم الملف أكبر من 5 MB' : 'The file is larger than 5 MB', onPick: () {}),
        const SizedBox(height: 12),
        AppReceiptPicker(state: AppReceiptState.uploading, title: '', hint: '', fileName: 'receipt-001.png', sizeLabel: '1.2 MB', progress: 0.4, preview: _photo(), onPick: () {}),
        const SizedBox(height: 12),
        AppReceiptPicker(state: AppReceiptState.uploaded, title: '', hint: '', fileName: 'receipt-001.png', sizeLabel: '1.2 MB', doneLabel: ar ? 'تم الرفع' : 'Uploaded', preview: _photo(), onPick: () {}, onRemove: () {}),
      ]),
  'timeline': (ar) => AppCard(
        padding: const EdgeInsets.all(16),
        child: AppTimeline(steps: [
          AppTimelineStep(title: ar ? 'أُرسل' : 'Sent', time: '10:00'),
          AppTimelineStep(title: ar ? 'تم الرفض' : 'Refused', time: '10:20', tone: AppMiniLabelTone.danger, note: ar ? 'المبلغ لا يطابق الإيصال' : 'The amount does not match the receipt'),
        ]),
      ),
  'timeline_pending': (ar) => AppCard(
        padding: const EdgeInsets.all(16),
        child: AppTimeline(steps: [
          AppTimelineStep(title: ar ? 'أُرسل' : 'Sent', time: '10:00'),
          AppTimelineStep(title: ar ? 'قيد المراجعة' : 'Under review', tone: AppMiniLabelTone.warning),
          AppTimelineStep(title: ar ? 'تم القبول' : 'Accepted', tone: AppMiniLabelTone.accent, done: false),
        ]),
      ),
  'transaction_row': (ar) => AppCard(
        child: Column(children: [
          AppTransactionRow(title: ar ? 'شحن رصيد' : 'Top up', subtitle: ar ? 'بنك · 10:20' : 'Bank · 10:20', amount: 5000000, sign: '+', gain: true, unit: _unit(), leading: _photo()),
          const AppDivider(),
          AppTransactionRow(title: ar ? 'تحويل إلى أحمد' : 'Transfer to Ahmed', subtitle: '09:12', amount: 250000, sign: '-', unit: _unit(), person: true),
          const AppDivider(),
          AppTransactionRow(title: ar ? 'سحب' : 'Withdraw', subtitle: '08:00', amount: 2000000, sign: '-', unit: _unit(), chip: AppStatusChip(label: ar ? 'معلّق' : 'Pending', tone: AppMiniLabelTone.warning)),
          const AppDivider(),
          AppTransactionRow(title: ar ? 'شحن رصيد' : 'Top up', subtitle: '07:30', amount: _big, sign: '+', struck: true, unit: _unit(), chip: AppStatusChip(label: ar ? 'مرفوض' : 'Rejected', tone: AppMiniLabelTone.danger)),
        ]),
      ),
  'recipient_tile': (ar) => Column(children: [
        AppRecipientTile(name: ar ? 'أحمد' : 'Ahmed', line: 'UID: 123456', chip: AppStatusChip(label: ar ? 'مستخدم' : 'User'), selected: true, onTap: () {}),
        const SizedBox(height: 12),
        AppRecipientTile(name: ar ? 'وكالة النجوم' : 'Stars Agency', line: 'ID: 123456', person: false, chip: AppStatusChip(label: ar ? 'وكالة شحن' : 'Charge agency', tone: AppMiniLabelTone.accent), selected: false, onTap: () {}),
        const SizedBox(height: 12),
        AppRecipientTile(name: ar ? 'أنت' : 'You', line: 'UID: 1', chip: AppStatusChip(label: ar ? 'أنت' : 'You', tone: AppMiniLabelTone.accent)),
      ]),
  'copy_field': (ar) => AppCard(
        child: Column(children: [
          AppCopyField(label: ar ? 'رقم الحساب' : 'Account number', value: 'EG12 0001 0002 0003 0004'),
          const AppDivider(),
          AppCopyField(label: ar ? 'المبلغ المطلوب' : 'Amount', value: r'$450.00', valueSize: 20),
        ]),
      ),
  'copy_field_copied': (ar) => AppCard(
        child: AppCopyField(label: ar ? 'رقم الحساب' : 'Account number', value: 'EG12 0001 0002 0003 0004'),
      ),
  'status_chip': (ar) => Wrap(spacing: 8, runSpacing: 8, children: [
        for (final t in AppMiniLabelTone.values.where((t) => t != AppMiniLabelTone.accentSolid && t != AppMiniLabelTone.success && t != AppMiniLabelTone.info)) AppStatusChip(label: ar ? 'الحالة' : t.name, tone: t),
      ]),
};

/// What a part needs done to it before its picture is taken.
final Map<String, Future<void> Function(WidgetTester tester)> _steps = {
  'copy_field_copied': (tester) async {
    await tester.tap(find.byKey(const ValueKey('app_copy_button')));
    await tester.pump();
  },
};

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  final roles = loadIdentities()['default']!;

  setUpAll(() async {
    await loadGoldenFonts();
  });

  for (final part in _parts.entries) {
    for (final look in [ThemeChoice.light, ThemeChoice.dark]) {
      for (final ar in [false, true]) {
        final name = '${part.key}_${look.name}_${ar ? 'rtl' : 'ltr'}';
        testWidgets('wallet kit $name', (tester) async {
          addTearDown(() => AppThemeMode.setForTest(null));
          tester.binding.defaultBinaryMessenger.setMockMethodCallHandler(SystemChannels.platform, (_) async => null);
          addTearDown(() => tester.binding.defaultBinaryMessenger.setMockMethodCallHandler(SystemChannels.platform, null));
          PanelColors.install({'light': roles['light'], 'dark': roles['dark']});
          AppThemeMode.setForTest(look);
          tester.view.physicalSize = const Size(360, 900);
          tester.view.devicePixelRatio = 1;
          addTearDown(tester.view.reset);
          final key = GlobalKey();
          await tester.pumpWidget(ScreenUtilInit(
            designSize: const Size(360, 800),
            builder: (_, __) => MaterialApp(
              debugShowCheckedModeBanner: false,
              theme: goldenTheme(ThemeData(fontFamily: 'AppFont')),
              builder: (context, c) => Directionality(
                textDirection: ar ? TextDirection.rtl : TextDirection.ltr,
                child: DefaultTextStyle.merge(style: const TextStyle(fontFamily: 'AppFont', fontFamilyFallback: ['NotoSansArabic']), child: c!),
              ),
              home: Scaffold(
                backgroundColor: ColorManager.scaffoldBg,
                body: Align(
                  alignment: Alignment.topCenter,
                  child: RepaintBoundary(
                    key: key,
                    child: ColoredBox(color: ColorManager.scaffoldBg, child: Padding(padding: const EdgeInsets.all(16), child: part.value(ar))),
                  ),
                ),
              ),
            ),
          ));
          await tester.pump(const Duration(milliseconds: 100));
          await _steps[part.key]?.call(tester);
          await tester.pump(const Duration(milliseconds: 100));
          expect(tester.takeException(), isNull);
          await expectLater(find.byKey(key), matchesGoldenFile('goldens/wallet_kit/$name.png'));
          await tester.pumpWidget(const SizedBox());
        });
      }
    }
  }
}
