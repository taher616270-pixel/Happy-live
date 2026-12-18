import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/app_modules.dart';
import 'package:general/src/core/base/look.dart';
import 'package:general/src/features/layout/layout_looks.dart';
import 'package:get_it/get_it.dart';
import 'package:hive/hive.dart';
import '../support/settle_cache_spaces.dart';

/// Every look a ready-made theme picks (the server's `Modules/Themes/Resources/presets/*.json`) is drawn by a `LookRegistration` of the feature that
/// owns the page. A preset that names a look nobody registers puts the page back to its default on every client that makes the theme, with no error.
///
/// The presets are read from the backend checkout named by I18N_SERVER_REPO (skipped when unset), like the translation guard. The registrations are
/// what the app really builds: every module of [appModules] registers into a fresh container, as the app does at start, and [lookRegistry] is read after
/// that. A pair whose owner has not registered it on this branch yet is listed in [_waiting]: the list only goes down (the test says so when one is
/// registered), and its size has a ceiling.
final String? _server = Platform.environment['I18N_SERVER_REPO'];

/// point=look pairs the presets pick that no feature registers yet (each owner removes his lines when his registration lands).
const List<String> _waiting = [
];

/// The size of [_waiting] today: exactly (a pair that leaves the list lowers it at once; a pair added raises it on purpose).
const int _waitingCeiling = 0;

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  final skip = _server == null ? 'set I18N_SERVER_REPO to the backend checkout' : null;
  late Directory hive;

  // a module may open a box or listen on a platform channel while it registers: the real app has both before it builds its container
  setUpAll(() {
    hive = Directory.systemTemp.createTempSync('theme_presets_hive');
    Hive.init(hive.path);
  });

  tearDownAll(() async {
    await settleCacheSpaces();
    await Hive.close();
    try {
      hive.deleteSync(recursive: true);
    } catch (_) {}
  });

  test('every look a theme template picks is registered by a feature (the modules really registered), or is on the explicit waiting list', tags: 'monorepo-only', () {
    final presets = Directory('$_server/Modules/Themes/Resources/presets');
    expect(presets.existsSync(), isTrue, reason: 'the backend checkout has no Modules/Themes presets');

    final picked = <String>{};
    for (final file in presets.listSync().whereType<File>().where((f) => f.path.endsWith('.json'))) {
      final template = jsonDecode(file.readAsStringSync()) as Map<String, dynamic>;
      final looks = (template['looks'] as Map?)?.cast<String, dynamic>() ?? const {};
      looks.forEach((point, look) => picked.add('$point=$look'));
    }
    expect(picked, isNotEmpty, reason: 'no template picks a look: the files were not read');

    final container = GetIt.asNewInstance()..allowReassignment = true;
    lookRegistry.clear();
    for (final module in appModules) {
      module.registerDependencies(container);
    }
    final registered = {
      for (final e in lookRegistry.all) '${e.point}=${e.look}',
      // the bar of a theme is drawn by a rule, not by a registration of its own: ask what the page asks
      for (final p in picked)
        if (p.startsWith('$layoutBarPoint=') && navBarLookOf(p.substring(layoutBarPoint.length + 1)) != null) p,
    };

    final missing = picked.difference(registered).toList()..sort();
    final waiting = List<String>.of(_waiting)..sort();
    final nowRegistered = waiting.where(registered.contains).toList();
    expect(nowRegistered, isEmpty, reason: 'registered now: take them out of _waiting: $nowRegistered');
    expect(waiting.length, equals(_waitingCeiling), reason: 'the waiting list and its size move together: a merge that takes a pair out lowers _waitingCeiling in the same commit');
    expect(missing, waiting,
        reason: 'a template picks a look no feature registers (a typo in the preset, or an owner who has not registered it): fix the preset, register the look, or (only for an owner who has not merged yet) list it in _waiting');
  }, skip: skip, timeout: const Timeout(Duration(minutes: 3)));
}
