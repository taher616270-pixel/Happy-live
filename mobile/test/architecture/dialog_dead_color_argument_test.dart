import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

import 'arch_scope.dart';
import 'package:general/src/core/index.dart';

/// `AppDialog.animated(color: ...)` is read by nothing: the dialog has no coloured part but its card (`surfaceColor`), its title and its text,
/// and its buttons are the kit's AppButton. 15 calls in 14 feature files still pass it (it did nothing for any of them), and a feature's file is
/// not for the kit's branch to touch, so the argument stays on `AppDialog.animated` as @Deprecated and these rows are the files whose owners
/// (or the merge) drop it, after which the argument, this file and its rows go. The number of a row only goes down, and no other file passes it.
const _callers = <String, int>{
  'features/live/presentation/profile/live_old_profile_permission_menu.dart': 1,
  'features/live/presentation/profile/live_profile_permission_menu.dart': 1,
  'features/live/presentation/widgets/live_end_confirm_dialog.dart': 1,
  'features/live/presentation/widgets/live_leave_dialog.dart': 1,
  'features/music/presentation/view/component/music_list.dart': 1,
  'features/music/presentation/view/music_server_page.dart': 1,
  'features/music/presentation/view/widgets/custom_item_widget.dart': 1,
  'features/room/presentation/component/buttons/basic_tool/basic_tool_dialog.dart': 2,
  'features/room/presentation/component/profile/component/new_profile_permission_menu.dart': 1,
  'features/room/presentation/component/profile/component/profile_permission_menu.dart': 1,
  'features/room/presentation/component/widgets/foreground_widget.dart': 1,
  'features/room/presentation/room_controller.dart': 1,
  'features/room_pk/presentation/pk_button.dart': 1,
};

const _call = 'AppDialog.animated(';

/// False for a row under `features/<name>/` when that feature's folder is not in this tree (a buyer's copy has only some features).
bool _featureInstalled(String path) {
  final parts = path.split('/');
  return parts[0] != 'features' || Directory('lib/src/features/${parts[1]}').existsSync();
}

bool _isNameChar(String c) => RegExp(r'[A-Za-z0-9_$]').hasMatch(c);

/// How many calls of [_call] in [source] pass `color:` among their own arguments (not in a widget built inside them).
int colorArguments(String source) {
  var found = 0;
  var from = 0;
  while (true) {
    final start = source.indexOf(_call, from);
    if (start < 0) return found;
    var i = start + _call.length;
    var depth = 1;
    var passes = false;
    while (i < source.length && depth > 0) {
      final c = source[i];
      if (c == "'" || c == '"') {
        i++;
        while (i < source.length && source[i] != c) {
          if (source[i] == r'\') i++;
          i++;
        }
      } else if (source.startsWith('//', i)) {
        while (i < source.length && source[i] != '\n') {
          i++;
        }
      } else if ('([{'.contains(c)) {
        depth++;
      } else if (')]}'.contains(c)) {
        depth--;
      } else if (depth == 1 && source.startsWith('color:', i) && !_isNameChar(source[i - 1])) {
        passes = true;
      }
      i++;
    }
    if (passes) found++;
    from = i;
  }
}

void main() {
  test('the scan counts a call that passes color: and nothing else', () {
    expect(colorArguments("AppDialog.animated(title: 'a', color: Colors.red)"), 1);
    expect(colorArguments("AppDialog.animated(\n  color: x,\n  title: 'a',\n)"), 1);
    expect(colorArguments("AppDialog.animated(title: 'a', surfaceColor: x, titleColor: y)"), 0, reason: 'other colours are read');
    expect(colorArguments("AppDialog.animated(child: Container(color: x))"), 0, reason: 'a widget built inside has its own colour');
    expect(colorArguments("AppDialog.animated(title: 'color: x')"), 0, reason: 'a string');
    expect(colorArguments("AppDialog.animated(title: 'a') // color: x"), 0);
    expect(colorArguments("AppDialog.animated(color: a); AppDialog.animated(color: b)"), 2);
  });

  test('only the files of the rows pass color: to AppDialog.animated, and no more times than the row says', () {
    final over = <String>[];
    final seen = <String, int>{};
    for (final f in Directory('lib/src').listSync(recursive: true).whereType<File>().where((f) => !f.uri.pathSegments.last.startsWith('zz_'))) {
      final path = f.path.replaceAll(r'\', '/').substring('lib/src/'.length);
      if (!path.endsWith('.dart') || path == 'core/ui/app_dialog.dart') continue;
      final n = colorArguments(f.readAsStringSync());
      if (n == 0) continue;
      seen[path] = n;
      if (n > (_callers[path] ?? 0)) over.add('$path: $n > ${_callers[path] ?? 0}');
    }
    expect(ArchScope.fromEnvironment().mine(over), isEmpty, reason: 'the `color` of AppDialog.animated is read by nothing: leave it out\n${over.join('\n')}');
    final stale = [for (final e in _callers.entries) if (_featureInstalled(e.key) && (seen[e.key] ?? 0) < e.value) '${e.key}: ${seen[e.key] ?? 0} < ${e.value}'];
    expect(ArchScope.fromEnvironment().paidOff(stale), isEmpty, reason: 'a file that dropped the argument lowers its row (a row at zero goes):\n${stale.join('\n')}');
  });

  testWidgets('AppDialog.animated: the `color` argument changes nothing, so the callers that pass it can drop it', (tester) async {
    addTearDown(() => AppThemeMode.setForTest(null));
    AppThemeMode.setForTest(ThemeChoice.light);
    Future<List<Object?>> render({Color? color}) async {
      await tester.pumpWidget(ScreenUtilInit(
        designSize: const Size(375, 812),
        builder: (_, __) => MaterialApp(
          theme: LightTheme.theme,
          // ignore: deprecated_member_use_from_same_package
          home: Scaffold(body: AppDialog.animated(title: 'Title', description: 'Text', color: color)),
        ),
      ));
      await tester.pump(const Duration(milliseconds: 400));
      final card = tester.widget<Container>(find.descendant(of: find.byType(Dialog), matching: find.byType(Container)).first);
      return [
        (card.decoration as BoxDecoration).color,
        tester.getSize(find.byType(Dialog)),
        [for (final b in tester.widgetList<AppButton>(find.byType(AppButton))) (b.label, b.variant)],
      ];
    }

    final plain = await render();
    final coloured = await render(color: const Color(0xFFFF0000));
    expect(coloured, plain);
  });
}
