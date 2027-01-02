import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

/// The invitation feature holds no colour of its own and no screen that stays dark in both looks: every colour is an `AppRole` of the look in
/// force. Two ways to stay gold or dark while the panel says otherwise are closed here:
///
///  * the dark column (`AppRole.fixedDark*`, `fixedAccent`, `PanelColors.of(`, `fixedDark:`) keeps a surface dark in the light look;
///  * a warm role (gold, amber, orange and their deep pairs) as the fill of a card, a page, a button or a divider makes the screen the same
///    gold for a buyer whose colour is red. A warm role is the ink of a coin amount and nothing else: the colour of a text, of an icon, or
///    the preferred ink of `ColorManager.readableInk`.
void main() {
  final legacy = RegExp(r'Color (?:get )?(\w+) = LegacyColors\.')
      .allMatches(File('lib/src/core/ui/color_manager.dart').readAsStringSync())
      .map((m) => m.group(1)!)
      .toList();

  final fixedColour = <String, RegExp>{
    'Color(0x literal': RegExp(r'\bColor\(\s*0x'),
    'Color.fromARGB/RGBO/from': RegExp(r'\bColor\.(?:fromARGB|fromRGBO|from)\('),
    'Material named colour': RegExp(r'\bColors\.(?!transparent\b)\w+'),
    'ColorManager fixed colour': RegExp(r'\bColorManager\.(?:' + legacy.join('|') + r')\b'),
    'LegacyColors': RegExp(r'\bLegacyColors\b'),
    'hex literal': RegExp(r"0x[0-9A-Fa-f]{8}\b|'#[0-9A-Fa-f]{3,8}'"),
  };
  final darkColumn = RegExp(r'\bfixedDark\w*|\bfixedAccent\b|\bPanelColors\.of\(');
  final warmRole = RegExp(r'\b(?:AppRole|ColorManager\.role)\.(?:gold|goldDeep|amber|amberDeep|orange|orangeDeep)\b');
  const inkCalls = {'colorExt', 'Icon', 'readableInk'};

  String code(String text) => text
      .split('\n')
      .map((l) => l.replaceFirst(RegExp(r'(?<!:)//.*$'), ''))
      .join('\n')
      .replaceAll(RegExp(r"'(?:\\.|[^'\\\n])*'|" r'"(?:\\.|[^"\\\n])*"'), "''");

  /// The call a warm role is an argument of, found by walking back to the first bracket nobody closed: the name before a `(`, or `<[>`
  /// for a list, `<{>` for a map or a block, `null` at the top level (a getter, a field).
  String? enclosing(String source, int at) {
    var depth = 0;
    for (var i = at - 1; i >= 0; i--) {
      final c = source[i];
      if (c == ')' || c == ']' || c == '}') {
        depth++;
      } else if (c == '(' || c == '[' || c == '{') {
        if (depth > 0) {
          depth--;
          continue;
        }
        if (c != '(') return '<$c>';
        return RegExp(r'([A-Za-z_]\w*)\s*$').firstMatch(source.substring(0, i))?.group(1) ?? '<(>';
      }
    }
    return null;
  }

  /// The warm roles in [text] that are not the ink of a text or an icon.
  List<String> warmFills(String text) {
    final source = code(text);
    return [
      for (final m in warmRole.allMatches(source))
        if (!inkCalls.contains(enclosing(source, m.start))) '${m.group(0)} in ${enclosing(source, m.start) ?? 'a getter or a field'}',
    ];
  }

  test('the scan knows what it looks for', () {
    expect(legacy, containsAll(['white', 'black', 'onDark', 'pink', 'grayMouce4']));

    expect(darkColumn.hasMatch('color: AppRole.fixedDarkBg,'), isTrue);
    expect(darkColumn.hasMatch('AppRole.fixedDarkText.withValues(alpha: 0.3)'), isTrue);
    expect(darkColumn.hasMatch('color: AppRole.fixedAccent'), isTrue);
    expect(darkColumn.hasMatch('final dark = PanelColors.of(Brightness.dark);'), isTrue);
    expect(darkColumn.hasMatch('AppScaffold(fixedDark: true, title: t)'), isTrue);
    expect(darkColumn.hasMatch('color: AppRole.surface'), isFalse);

    // A warm role as the fill of anything is caught, however it reaches the widget.
    expect(warmFills('Container(decoration: BoxDecoration(color: AppRole.gold))'), hasLength(1));
    expect(warmFills('LinearGradient(colors: [AppRole.gold, AppRole.goldDeep])'), hasLength(2));
    expect(warmFills('Divider(color: AppRole.gold.withValues(alpha: 0.4))'), hasLength(1));
    expect(warmFills('AppButton.styled(backgroundColor: AppRole.orange, title: t)'), hasLength(1));
    expect(warmFills('Border.all(color: AppRole.amber, width: 1.5)'), hasLength(1));
    expect(warmFills('final c = Color.lerp(AppRole.surface, AppRole.goldDeep, 0.25)!;'), hasLength(1));
    expect(warmFills('static Color get gold3 => AppRole.goldDeep;'), hasLength(1));
    expect(warmFills('static List<Color> get g => [AppRole.amber, AppRole.amberDeep];'), hasLength(2));
    expect(warmFills('final x = ColorManager.role.orangeDeep;'), hasLength(1));
    expect(warmFills('BoxDecoration(\n  color: AppRole.gold,\n)'), hasLength(1), reason: 'a call split over lines');
    // The ink of a coin amount is not.
    expect(warmFills('context.bodyMedium.size(34).bold.colorExt(AppRole.gold)'), isEmpty);
    expect(warmFills('Icon(Icons.card_giftcard, color: AppRole.gold, size: 24)'), isEmpty);
    expect(warmFills('ColorManager.readableInk(AppRole.gold, [AppRole.surface], minRatio: 3)'), isEmpty);
    expect(warmFills('// AppRole.gold is the colour of a coin'), isEmpty, reason: 'a comment');
    expect(warmFills("final s = 'AppRole.gold (coin)';"), isEmpty, reason: 'a string');
  });

  test('no file under features/invitation holds a fixed colour, the dark column or a warm role as a fill', () {
    final hits = <String>[];
    for (final f in Directory('lib/src/features/invitation').listSync(recursive: true).whereType<File>()) {
      if (!f.path.endsWith('.dart')) continue;
      final text = f.readAsStringSync().replaceAll('\r', '');
      final raw = text.split('\n');
      final lines = code(text).split('\n');
      for (var i = 0; i < raw.length; i++) {
        if (raw[i].trimLeft().startsWith('//')) continue;
        fixedColour.forEach((name, re) {
          if (re.hasMatch(raw[i])) hits.add('${f.path}:${i + 1} [$name] ${raw[i].trim()}');
        });
        if (darkColumn.hasMatch(lines[i])) hits.add('${f.path}:${i + 1} [dark column] ${raw[i].trim()}');
      }
      hits.addAll(warmFills(text).map((w) => '${f.path} [warm role as a fill] $w'));
    }
    expect(hits, isEmpty, reason: hits.join('\n'));
  });

  test('nothing in the feature or its tests is named after the gold: no file gold_*, no class Gold<Name>', () {
    // The screen is not gold any more, so its cards are not called that. (The `gold` role itself stays what it is: the colour of a coin.)
    // The pattern is written in two pieces so that this file is not a hit of itself.
    final goldName = RegExp(r'\b' 'Go' r'ld[A-Z_]\w*');
    final hits = <String>[];
    for (final root in ['lib/src/features/invitation', 'test/features/invitation']) {
      for (final f in Directory(root).listSync(recursive: true).whereType<File>()) {
        final base = f.uri.pathSegments.last;
        if (base.toLowerCase().startsWith('go' 'ld_')) hits.add('${f.path} [file name]');
        if (!base.endsWith('.dart')) continue;
        final lines = f.readAsStringSync().replaceAll('\r', '').split('\n');
        for (var i = 0; i < lines.length; i++) {
          if (goldName.hasMatch(lines[i])) hits.add('${f.path}:${i + 1} ${lines[i].trim()}');
        }
      }
    }
    expect(hits, isEmpty, reason: hits.join('\n'));
  });
}
