import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

import 'arch_scope.dart';

/// One tab system: a screen picks the KIND of its tab bar (`AppTabKind.underline`, `pill`, `onPicture`), never its colour or its shape. The old
/// ways to paint your own tabs are still on `AppTabBar` and `AppHeaderTabBar` as @Deprecated (`variant`, `activeStyle`, `inactiveStyle`, `indicator`,
/// `trackColor`, `indicatorColor`, `activeColor`, `inactiveColor`, and `color` of the header bar), because the screens that pass them are not the kit's to
/// edit. This is the list of those screens, file by file, with how many of those arguments each one passes. A number only goes down (a file that drops an
/// argument lowers its row, a row at zero goes), and no file that is not in a table may pass one. `_open` are the features that are open (their owners
/// drop the arguments now); `_closed` are the rest, which go with
/// their feature. Rows of a feature that is not installed in this tree are skipped.
const _open = <String, int>{
};
const _closed = <String, int>{
  'features/gift/presentation/view/gift_sheet_base_design.dart': 3,
  'features/gift/presentation/view/widgets/search_textfield.dart': 5,
  'features/music/presentation/view/music_server_page.dart': 2,
  'features/room/presentation/component/room_header/number_of_visitor/visitors_room_screen/widgets/visitor_tab_bar.dart': 1,
  'features/room/presentation/component/room_header/rank_room/view/components/header_tab_bar_body.dart': 3,
  'features/room/presentation/component/room_header/rank_room/view/components/tab_bar_body.dart': 3,
  'features/room/presentation/home/view/components/tab_bar_body.dart': 1,
  'features/room/presentation/home_rooms/view/rooms_sticky_home.dart': 6,
  'features/room/presentation/setting/view/setting_page.dart': 4,
  'features/room_emoji/presentation/buttons/emojie_widget.dart': 3,
  'features/targets/view/unit_target_stats_card.dart': 1,
  'features/room/home_looks/header_tabs/widgets/bar_games_header_bar.dart': 5,
};
const _names = ['AppTabBar', 'AppHeaderTabBar'];
const _overrides = {'indicatorColor', 'trackColor', 'activeColor', 'inactiveColor', 'indicator', 'activeStyle', 'inactiveStyle', 'variant', 'color'};

/// False for a row under `features/<name>/` when that feature's folder is not in this tree (a buyer's copy has only some features).
bool _featureInstalled(String path) {
  final parts = path.split('/');
  return parts[0] != 'features' || Directory('lib/src/features/${parts[1]}').existsSync();
}

bool _isNameChar(String c) => RegExp(r'[A-Za-z0-9_$]').hasMatch(c);

/// How many of the old paint arguments the tab-bar calls in [source] pass among their own arguments (not in a widget built inside them).
int overrideArguments(String source) {
  var found = 0;
  for (final name in _names) {
    final call = '$name(';
    var from = 0;
    while (true) {
      final start = source.indexOf(call, from);
      if (start < 0) break;
      if (start > 0 && _isNameChar(source[start - 1])) {
        from = start + call.length;
        continue;
      }
      var i = start + call.length;
      var depth = 1;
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
        } else if (depth == 1 && (i == 0 || !_isNameChar(source[i - 1]))) {
          for (final o in _overrides) {
            if (source.startsWith(o, i) && RegExp(r'^\s*:').hasMatch(source.substring(i + o.length, (i + o.length + 4).clamp(0, source.length)))) found++;
          }
        }
        i++;
      }
      from = i;
    }
  }
  return found;
}

void main() {
  test('the scan counts the old paint arguments of a tab bar call and nothing else', () {
    expect(overrideArguments("AppTabBar(labels: ['a'])"), 0);
    expect(overrideArguments("AppTabBar(labels: ['a'], activeColor: x, inactiveColor: y)"), 2);
    expect(overrideArguments('AppTabBar(\n  indicator: AppTabIndicator(indicatorColor: x),\n)'), 1, reason: 'an argument of a widget built inside is not the bar\'s');
    expect(overrideArguments('AppHeaderTabBar(color: x, tabs: t)'), 1);
    expect(overrideArguments('AppHeaderTabBar(tabs: [AppHeaderTab(label: l)], kind: AppTabKind.onPicture)'), 0);
    expect(overrideArguments("AppTabBar(labels: ['activeColor: x'])"), 0, reason: 'a string');
    expect(overrideArguments('AppTabBar(labels: l) // color: x'), 0);
    expect(overrideArguments('AppTabBar(variant: AppTabBarVariant.pill, labels: l); AppTabBar(trackColor: x)'), 2);
    expect(overrideArguments('MyAppTabBar(color: x)'), 0, reason: 'another widget');
    expect(overrideArguments('AppTabBar(labels: l, textColor: x, isColor: y)'), 0);
  });

  test('only the files of the tables pass the old paint arguments, and no more of them than the row says', () {
    final rows = {..._open, ..._closed};
    final over = <String>[];
    final seen = <String, int>{};
    for (final f in Directory('lib/src').listSync(recursive: true).whereType<File>().where((f) => !f.uri.pathSegments.last.startsWith('zz_'))) {
      final path = f.path.replaceAll(r'\', '/').substring('lib/src/'.length);
      if (!path.endsWith('.dart') || path == 'core/ui/app_tab_bar.dart') continue;
      final n = overrideArguments(f.readAsStringSync());
      if (n == 0) continue;
      seen[path] = n;
      if (n > (rows[path] ?? 0)) over.add('$path: $n > ${rows[path] ?? 0}');
    }
    expect(ArchScope.fromEnvironment().mine(over), isEmpty, reason: 'pick a kind (AppTabKind) and leave the colour and the shape to the kit\n${over.join('\n')}');
    final stale = [for (final e in rows.entries) if (_featureInstalled(e.key) && (seen[e.key] ?? 0) < e.value) '${e.key}: ${seen[e.key] ?? 0} < ${e.value}'];
    expect(ArchScope.fromEnvironment().paidOff(stale), isEmpty, reason: 'a file that dropped an argument lowers its row (a row at zero goes):\n${stale.join('\n')}');
  });
}
