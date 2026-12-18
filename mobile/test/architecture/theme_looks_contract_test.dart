import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/app_modules.dart';
import 'package:general/src/core/base/look.dart';
import 'package:general/src/features/layout/layout_looks.dart';
import 'package:get_it/get_it.dart';
import 'package:hive/hive.dart';
import '../support/settle_cache_spaces.dart';

/// The two halves of a theme must say the same thing: the server declares, per page (point), the looks an admin can pick
/// (`slots.theme_looks` of every `Modules/*/feature.json`, and `Modules/Themes/Resources/base_looks.json` for the app's own pages), and the app registers
/// a [LookRegistration] for each of them. A look declared and not registered is a theme that picks it and the page draws its default with no error; a look
/// registered and not declared can never be picked.
///
/// The server is read from the backend checkout named by I18N_SERVER_REPO (skipped when unset), like the presets guard; the registrations are what the
/// app really builds (every module of [appModules] registers into a fresh container).
final String? _server = Platform.environment['I18N_SERVER_REPO'];

/// Points the app keeps for itself (a page that follows another point, never picked on its own).
const Set<String> _appOnlyPoints = {'voice_rooms.home_me'};

/// The looks of each page: the ones an owner must draw (`required`) and the page's own default, which an owner may register or leave to the page.
({Map<String, Set<String>> required, Map<String, String> defaults}) _declared(String root) {
  final out = <String, Set<String>>{};
  final defaults = <String, String>{};
  void read(List items) {
    for (final item in items.cast<Map<String, dynamic>>()) {
      final point = item['point'] as String;
      for (final look in (item['looks'] as List).cast<Map<String, dynamic>>()) {
        if (look['default'] == true) {
          defaults[point] = look['id'] as String;
        } else {
          out.putIfAbsent(point, () => <String>{}).add(look['id'] as String);
        }
      }
      out.putIfAbsent(point, () => <String>{});
    }
  }

  for (final dir in Directory('$root/Modules').listSync().whereType<Directory>()) {
    final file = File('${dir.path}/feature.json');
    if (!file.existsSync()) continue;
    final manifest = jsonDecode(file.readAsStringSync()) as Map<String, dynamic>;
    final looks = (manifest['slots'] as Map?)?['theme_looks'];
    if (looks is List) read(looks);
  }
  read(jsonDecode(File('$root/Modules/Themes/Resources/base_looks.json').readAsStringSync()) as List);
  return (required: out, defaults: defaults);
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  // only an unset variable skips (like the presets guard); a variable that points at a checkout without the declarations FAILS: a silent skip protects nothing
  final skip = _server == null ? 'set I18N_SERVER_REPO to the backend checkout' : null;
  late Directory hive;

  setUpAll(() {
    hive = Directory.systemTemp.createTempSync('theme_looks_contract_hive');
    Hive.init(hive.path);
  });

  tearDownAll(() async {
    await settleCacheSpaces();
    await Hive.close();
    try {
      hive.deleteSync(recursive: true);
    } catch (_) {}
  });

  test('every look the server declares for a page is registered by the app, and every look the app registers is declared', tags: 'monorepo-only', () {
    final base = File('$_server/Modules/Themes/Resources/base_looks.json');
    expect(base.existsSync(), isTrue, reason: 'I18N_SERVER_REPO ($_server) has no Modules/Themes/Resources/base_looks.json: the backend checkout is wrong or the sync did not send it');
    final read = _declared(_server!);
    final declared = read.required;
    expect(declared, isNotEmpty, reason: 'no theme_looks were read: the backend checkout is wrong');

    final container = GetIt.asNewInstance()..allowReassignment = true;
    lookRegistry.clear();
    for (final module in appModules) {
      module.registerDependencies(container);
    }
    final registered = <String, Set<String>>{};
    for (final e in lookRegistry.all) {
      if (_appOnlyPoints.contains(e.point)) continue;
      registered.putIfAbsent(e.point, () => <String>{}).add(e.look);
    }

    // the bar of a theme is drawn by a rule, not by a registration of its own: ask what the page asks
    for (final look in declared[layoutBarPoint] ?? const <String>{}) {
      if (navBarLookOf(look) != null) registered.putIfAbsent(layoutBarPoint, () => <String>{}).add(look);
    }

    final notRegistered = <String>[
      for (final p in declared.entries)
        for (final look in p.value.difference(registered[p.key] ?? <String>{})) '${p.key}=$look',
    ]..sort();
    final notDeclared = <String>[
      for (final p in registered.entries)
        for (final look in p.value.difference({...?declared[p.key], if (read.defaults[p.key] != null) read.defaults[p.key]!})) '${p.key}=$look',
    ]..sort();
    expect(notRegistered, isEmpty, reason: 'the server offers these looks and no feature of the app draws them: register them (or drop them from the feature.json)');
    expect(notDeclared, isEmpty, reason: 'the app registers these looks and no feature.json declares them: an admin can never pick them');
  }, skip: skip, timeout: const Timeout(Duration(minutes: 3)));
}
