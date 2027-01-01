import 'dart:io';
import 'package:general/src/features/vip/vip_routes.dart';

import 'package:flutter_test/flutter_test.dart';

/// Every route the app navigates to must have a case that handles it.
///
/// `RouteGenerator` ends in a `default` that walks `appModules` and, finding
/// nothing, returns a screen reading "غير موجود". A route name with no case
/// therefore does not fail the build, does not fail `flutter analyze`, and
/// does not throw. It renders a dead end - at runtime, and only for whoever
/// happens to take that path.
///
/// One was live and reachable: a tapped VIP notification pushed
/// `Routes.vipPage` ("/vip_page"), which nothing anywhere handled. The screen
/// it was always meant to open is `VipRoutes.vipScreen`, handled in VipModule.
/// Four characters apart, and it predated the module work entirely - the dead
/// constant sitting next to the live one is what made it look right.
///
/// The risk grew when routing moved from one central switch into eighteen
/// per-feature modules: a case is now easy to leave behind in a file nobody
/// is reading. Both halves are read out of the source here and compared.
void main() {
  /// Pushed, unhandled, and knowingly left that way. Each entry states why.
  /// This map may only shrink.
  const knownUnreachablePushes = <String, String>{};

  /// Declared and referenced nowhere. Most belong to the orphaned screens
  /// above, so they are recorded rather than deleted: removing the name would
  /// hide which screens are stranded. This list may only shrink.
  const deadRouteConstants = <String>{};

  final pushRe =
      RegExp(r'push[A-Za-z]*Named[A-Za-z]*\(\s*(?:[^,()]*,\s*)?Routes\.(\w+)');
  final caseRe = RegExp(r'case\s+Routes\.(\w+)\s*:');

  List<File> dartFiles() => Directory('lib/src')
      .listSync(recursive: true)
      .whereType<File>()
      .where((f) => f.path.endsWith('.dart'))
      .toList();

  // walks the routes the features push and handle; --base-only deletes them
  test('every pushed route name has a matching case', () {
    final pushed = <String, Set<String>>{};
    final handled = <String>{};

    for (final f in dartFiles()) {
      final src = f.readAsStringSync();
      for (final m in caseRe.allMatches(src)) {
        handled.add(m.group(1)!);
      }
      for (final m in pushRe.allMatches(src)) {
        final lineStart = src.lastIndexOf('\n', m.start) + 1;
        if (src.substring(lineStart, m.start).trimLeft().startsWith('//')) continue;
        (pushed[m.group(1)!] ??= {}).add(f.path.replaceAll(r'\', '/'));
      }
    }

    final orphans = pushed.keys
        .where((r) => !handled.contains(r))
        .where((r) => !knownUnreachablePushes.containsKey(r))
        .toList()
      ..sort();

    expect(
      orphans,
      isEmpty,
      reason: 'Navigated to, but no `case Routes.<name>:` handles them, so the '
          'app renders its "not found" screen. Point the push at the route that '
          'exists, or add the case:\n'
          '${orphans.map((r) => '  Routes.$r  <- ${pushed[r]!.join(", ")}').join("\n")}',
    );

    // The ledger has to stay honest in the other direction too: an entry that
    // got fixed must be removed, or it silences the next real one.
    final stale = knownUnreachablePushes.keys
        .where((r) => handled.contains(r) || !pushed.containsKey(r))
        .toList()
      ..sort();

    expect(stale, isEmpty,
        reason: 'These are handled now (or no longer pushed). Drop them from '
            'knownUnreachablePushes so the guard covers them again: $stale');
  }, tags: ['skip-base-only']);

  // counts the route constants the features use; --base-only deletes them
  test('the dead-route-constant ledger only shrinks', () {
    const routesPath = 'lib/src/core/routes/routes.dart';
    final declared = RegExp(r'static const String (\w+)\s*=')
        .allMatches(File(routesPath).readAsStringSync())
        .map((m) => m.group(1)!)
        .toSet();

    final used = <String>{};
    for (final f in dartFiles()) {
      if (f.path.replaceAll(r'\', '/').endsWith(routesPath)) continue;
      for (final m in RegExp(r'Routes\.(\w+)').allMatches(f.readAsStringSync())) {
        used.add(m.group(1)!);
      }
    }

    final dead = declared.difference(used);

    final newlyDead = dead.difference(deadRouteConstants).toList()..sort();
    expect(
      newlyDead,
      isEmpty,
      reason: 'New route constants with no reference anywhere. A dead name '
          'beside a live one is exactly how /vip_page got pushed instead of '
          '/vip_screen:\n${newlyDead.map((r) => '  Routes.$r').join("\n")}',
    );

    final revived = deadRouteConstants.difference(dead).toList()..sort();
    expect(revived, isEmpty,
        reason: 'These are in use (or deleted) now - remove them from '
            'deadRouteConstants so the list keeps meaning something: $revived');
  }, tags: ['skip-base-only']);
}
