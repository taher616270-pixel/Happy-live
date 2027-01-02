// The hero card of the invite screen puts a chip (the invitation code) and three discs (share, copy, fill in) on the accent, in the
// accent's own ink. A layer of that ink over the accent pulls the fill toward the text: the label on the chip read 4.37:1 on the default
// green and 4.22:1 on red in the light look, on cards that read 5.48:1 and 4.83:1. This measures what the card paints, on the identities
// the product ships and on a sweep of accents, in both looks: every text on the chip reads at 4.5:1, every icon on the chip or a disc at
// 3:1, and neither is ever worse than the card it sits on.

import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/invitation/presentation/view/widgets/invite_commission_card.dart';

import 'invitation_fakes.dart';

class _Identity {
  const _Identity(this.name, this.light, this.dark);

  final String name;
  final Map<String, String> light;
  final Map<String, String> dark;
}

/// The identities of the product's shots: the bundled green, a red buyer, yellow on cream. Their inks are the ones the panel gives.
const _shipped = <_Identity>[
  _Identity('bundled green', {'primary': '#047857', 'on_primary': '#FFFFFF', 'primary_edge': '#047857'},
      {'primary': '#06A779', 'on_primary': '#0B1221', 'primary_edge': '#06A779'}),
  _Identity('red', {'primary': '#DC2626', 'on_primary': '#FFFFFF', 'primary_edge': '#DC2626'},
      {'primary': '#E76C6C', 'on_primary': '#0B1221', 'primary_edge': '#E76C6C'}),
  _Identity('yellow on cream', {'primary': '#FFD400', 'on_primary': '#0B1020', 'primary_edge': '#FFD400'},
      {'primary': '#FFD400', 'on_primary': '#1A1811', 'primary_edge': '#FFD400'}),
];

String _hex(Color c) => '#${(c.toARGB32() & 0xFFFFFF).toRadixString(16).padLeft(6, '0').toUpperCase()}';

/// A sweep of accents: twelve hues at three depths, mid greys, and the two ends. The ink is the more readable of white and black, the
/// way the panel picks it; an accent whose best ink is under 4.5:1 is not a legible identity and is left out.
List<_Identity> _sweep() {
  final accents = <Color>[
    for (var hue = 0; hue < 360; hue += 30)
      for (final depth in const [(0.75, 0.32), (0.75, 0.45), (0.65, 0.58)]) HSLColor.fromAHSL(1, hue.toDouble(), depth.$1, depth.$2).toColor(),
    const Color(0xFF767676),
    const Color(0xFF6B6B6B),
    const Color(0xFF8A8A8A),
    const Color(0xFFF5E663),
    const Color(0xFF1B2A4A),
  ];
  final out = <_Identity>[];
  for (final accent in accents) {
    final ink = ColorManager.inkOn(accent);
    if (ColorManager.contrastRatio(ink, accent) < 4.5) continue;
    final roles = {'primary': _hex(accent), 'on_primary': _hex(ink), 'primary_edge': _hex(accent)};
    out.add(_Identity('accent ${_hex(accent)}', roles, roles));
  }
  return out;
}

void main() {
  late Directory hiveDir;

  setUpAll(() async {
    hiveDir = Directory.systemTemp.createTempSync('invite_contrast_hive_');
    Hive.init(hiveDir.path);
    await Hive.openBox(KeysManager.USER_BOX);
    await Hive.box(KeysManager.USER_BOX).put(KeysManager.LANG_CODE_KEY, 'ar');
  });

  tearDownAll(() async {
    await Hive.close();
    try {
      hiveDir.deleteSync(recursive: true);
    } on FileSystemException {
      // The temp folder is the OS's to clean.
    }
  });

  Future<void> pumpCard(WidgetTester tester) async {
    await tester.pumpWidget(const SizedBox());
    await tester.pumpWidget(ScreenUtilInit(
      designSize: const Size(375, 900),
      builder: (_, __) => MaterialApp(
        theme: LightTheme.theme,
        builder: (ctx, w) => Directionality(textDirection: TextDirection.rtl, child: w!),
        home: Scaffold(body: SingleChildScrollView(child: InviteCommissionCard(onShare: () async {}))),
      ),
    ));
    await tester.pump(const Duration(milliseconds: 100));
  }

  double ratio(Color a, Color b) => ColorManager.contrastRatio(a, b);

  /// What is wrong with the chip and the discs the card paints now, for the identity in force.
  List<String> problems(WidgetTester tester, String who) {
    final accent = AppRole.accent;
    final ink = AppRole.onAccent;
    final card = ratio(ink, accent);
    final out = <String>[];

    void check(String what, Color fill, Iterable<Color> texts, Iterable<Color> icons) {
      for (final t in texts) {
        if (ratio(t, fill) < 4.5) out.add('$who, $what: a text reads ${ratio(t, fill).toStringAsFixed(2)}:1 on its fill (4.5 needed)');
      }
      for (final i in icons) {
        if (ratio(i, fill) < 3) out.add('$who, $what: an icon reads ${ratio(i, fill).toStringAsFixed(2)}:1 on its fill (3 needed)');
      }
      if (ratio(ink, fill) < card - 0.005) {
        out.add('$who, $what: the ink reads ${ratio(ink, fill).toStringAsFixed(2)}:1 on it, worse than on the card (${card.toStringAsFixed(2)}:1)');
      }
    }

    Color fillOf(Container c) => Color.alphaBlend((c.decoration! as BoxDecoration).color!, accent);

    final chip = find.byKey(const ValueKey('invite_code_chip'));
    check(
      'the code chip',
      fillOf(tester.widget<Container>(chip)),
      tester.widgetList<Text>(find.descendant(of: chip, matching: find.byType(Text))).map((t) => t.style!.color!),
      tester.widgetList<Icon>(find.descendant(of: chip, matching: find.byType(Icon))).map((i) => i.color!),
    );

    final discs = find.descendant(
      of: find.byType(InviteCommissionCard),
      matching: find.byWidgetPredicate((w) => w is Container && w.decoration is BoxDecoration && (w.decoration as BoxDecoration).shape == BoxShape.circle),
    );
    if (discs.evaluate().length != 3) out.add('$who: the card draws ${discs.evaluate().length} discs, not three');
    for (final disc in tester.widgetList<Container>(discs)) {
      check(
        'a disc',
        fillOf(disc),
        const [],
        tester.widgetList<Icon>(find.descendant(of: find.byWidget(disc), matching: find.byType(Icon))).map((i) => i.color!),
      );
    }
    return out;
  }

  test('the sweep is wide enough to mean something', () {
    expect(_sweep().length, greaterThanOrEqualTo(36));
  });

  for (final look in const {ThemeChoice.light: Brightness.light, ThemeChoice.dark: Brightness.dark}.entries) {
    testWidgets('the chip and the discs read as well as the card, on every identity (${look.key.name} look)', (tester) async {
      AppThemeMode.setForTest(look.key);
      addTearDown(() => AppThemeMode.setForTest(null));
      MyDataModel.fromJson(const <String, dynamic>{'id': 482913, 'name': 'Dina'});
      addTearDown(() => MyDataModel.getInstance().clearInstance());
      await registerFakeInvitation();
      addTearDown(di.reset);
      tester.view.physicalSize = const Size(375, 900);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);

      final found = <String>[];
      var measured = 0;
      for (final id in [..._shipped, ..._sweep()]) {
        PanelColors.install({'version': id.name, 'light': id.light, 'dark': id.dark});
        expect(ratio(AppRole.onAccent, AppRole.accent), greaterThanOrEqualTo(4.5), reason: '${id.name} must itself be legible, or a pass proves nothing');
        await pumpCard(tester);
        found.addAll(problems(tester, id.name));
        measured++;
      }
      expect(measured, greaterThanOrEqualTo(39));
      expect(found, isEmpty, reason: '\n${found.join('\n')}');
    });
  }
}
