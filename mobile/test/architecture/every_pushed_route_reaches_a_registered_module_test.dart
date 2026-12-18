import 'dart:io';

import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';

import 'arch_scope.dart';
import 'switched_off.dart';
import 'package:general/src/app_modules.dart';
import 'package:general/src/core/base/feature_module.dart';

/// A pushed route name that no module answers does not crash and does not fail
/// the build. `RouteGenerator.onGenerateRoute` walks `appModules`, gets `null`
/// from every one of them, and returns a "not found" Scaffold. The build is
/// green, `flutter analyze` is green, and the dead end exists only for the
/// user who takes that path.
///
/// It shipped: a tapped VIP notification pushed `Routes.vipPage`
/// ("/vip_page"), a constant declared next to the live `VipRoutes.vipScreen`
/// ("/vip_screen") and handled by nothing. The first test below replays that
/// exact call site and asserts this guard reports it.
///
/// The guard is deliberately not a name count. Names are only how a call site
/// is found; whether it *arrives* is decided by asking the real runtime
/// registry - the same `appModules` list `RouteGenerator` walks - for a route
/// for the real route string. A module file that exists but was never added to
/// `appModules` therefore fails here even though its `case` sits in the source.
void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  // Ledgers. Both may only shrink; the guard asserts that too.

  /// Pushed, arrives nowhere, and knowingly left that way.
  const knownBrokenPushes = <String, String>{};

  /// Route names handled by the RouteGenerator switch instead of a module.
  /// Verified against the router source below so the list cannot drift.
  const handledByRouterItself = <String>{};

  /// Push sites whose route argument is not a literal `Routes.x`, so no static
  /// reader can tell where they land. Each is a forwarder that re-pushes its
  /// caller argument, i.e. covered at the caller. A new entry here is a new
  /// blind spot and has to be justified before it is added.
  const unanalyzablePushSites = <String>{
    'lib/src/core/constants/extensions.dart:106',
    'lib/src/core/constants/extensions.dart:114',
    'lib/src/core/constants/extensions.dart:122',
    // NotificationRoute of the chats feature (AG-25): `_go` pushes a
    // PushDestination record whose `route` is always a Routes.x constant
    // chosen in groupChatPushDestination / directChatPushDestination above it.
    'lib/src/features/chats/chat_push_routes.dart:47',
    // A tapped local notification reopens the route its own payload carries (two sites, one per branch):
    // showOpenNotification writes 'open-route' from the route its caller passes, and its only caller passes a
    // ReelsRoutes constant.
    'lib/src/core/services/notification/notification_service.dart:256',
    'lib/src/core/services/notification/notification_service.dart:259',
    // The route of the first-run step a feature registered in the launch.first_run place (the step names it).
    'lib/src/features/auth/presentation/splash/bloc/splash_bloc.dart:62',
    // The withdrawal add-on's own screen: '/withdrawal' is the route that add-on registers (AgencyWithdrawalDoor.route),
    // not a Routes.x of the base, so the guard cannot read it.
    'lib/src/features/agency/agency_withdrawal_door.dart:41',
    // A forwarder: _open re-pushes its caller's argument, and every caller passes a ChargeAgencyRoutes constant.
    'lib/src/features/payment_gateways/presentation/charge_agency/charge_agency_screen.dart:45',
  };

  const routesPath = 'lib/src/core/routes/routes.dart';
  const routerPath = 'lib/src/core/routes/routes_manager.dart';

  List<File> dartFiles(String dir) => Directory(dir)
      .listSync(recursive: true)
      .whereType<File>()
      .where((f) => f.path.endsWith('.dart'))
      .toList();

  String posix(String p) => p.replaceAll(Platform.pathSeparator, '/');

  /// Blanks out comments and string bodies so a commented-out push, or a route
  /// name mentioned in prose, is not read as a call site. Offsets are
  /// preserved so line numbers stay exact.
  String stripCommentsAndStrings(String s) {
    const backslash = 92;
    final b = StringBuffer();
    var i = 0;
    while (i < s.length) {
      final c = s[i];
      if (c == '/' && i + 1 < s.length) {
        if (s[i + 1] == '/') {
          while (i < s.length && s[i] != '\n') {
            b.write(' ');
            i++;
          }
          continue;
        }
        if (s[i + 1] == '*') {
          while (i + 1 < s.length && !(s[i] == '*' && s[i + 1] == '/')) {
            b.write(s[i] == '\n' ? '\n' : ' ');
            i++;
          }
          i += 2;
          b.write('  ');
          continue;
        }
      }
      if (c == "'" || c == '"') {
        final quote = c;
        b.write(' ');
        i++;
        while (i < s.length && s[i] != quote) {
          if (s.codeUnitAt(i) == backslash) {
            b.write(' ');
            i++;
          }
          if (i < s.length) {
            b.write(s[i] == '\n' ? '\n' : ' ');
            i++;
          }
        }
        if (i < s.length) {
          b.write(' ');
          i++;
        }
        continue;
      }
      b.write(c);
      i++;
    }
    return b.toString();
  }

  /// Every call that hands a name to the router. `popUntil` and
  /// `ModalRoute.withName` are excluded on purpose: they match a route already
  /// on the stack and never ask the generator for one.
  const pushCalls = [
    'pushNamed',
    'pushNamedRoute',
    'pushReplacementNamed',
    'pushReplacementNamedRoute',
    'pushNamedAndRemoveUntil',
    'popAndPushNamed',
    'restorablePushNamed',
    'restorablePushNamedAndRemoveUntil',
    'restorablePushReplacementNamed',
  ];

  /// The argument expression starting at [start], up to the top-level comma or
  /// the closing bracket.
  List<dynamic> argAt(String src, int start) {
    var i = start, depth = 0;
    final buf = StringBuffer();
    while (i < src.length) {
      final c = src[i];
      if ('([{'.contains(c)) depth++;
      if (')]}'.contains(c)) {
        if (depth == 0) break;
        depth--;
      }
      if (c == ',' && depth == 0) break;
      buf.write(c);
      i++;
    }
    return [buf.toString().trim(), i];
  }

  /// Route constant name -> call sites, plus the sites nothing could be read
  /// from. A function over a source map, so the regression test can run the
  /// very same reader over the source that shipped the bug.
  Map<String, dynamic> collectPushes(Map<String, String> sources) {
    final callRe = RegExp(r'\b(' + pushCalls.join('|') + r')\s*\(');
    // `Routes.x` (core) is keyed by its bare name; a route name a feature owns
    // (`FamilyRoutes.x`, `MomentRoutes.x`) is keyed `Class.x`.
    final routeRe = RegExp(r'\b(\w*Routes)\.(\w+)\b');
    String keyOf(RegExpMatch r) =>
        r.group(1) == 'Routes' ? r.group(2)! : '${r.group(1)}.${r.group(2)}';
    final identRe = RegExp(r'^[A-Za-z_][\w.!]*$');

    final pushed = <String, Set<String>>{};
    final unanalyzable = <String>[];

    sources.forEach((path, raw) {
      final src = stripCommentsAndStrings(raw);
      for (final m in callRe.allMatches(src)) {
        var arg = argAt(src, m.end);
        // Navigator.pushNamed(context, name): the route is the second arg.
        if (!routeRe.hasMatch(arg[0] as String) &&
            (identRe.hasMatch(arg[0] as String) ||
                (arg[0] as String).endsWith(' as BuildContext')) &&
            (arg[1] as int) < src.length &&
            src[arg[1] as int] == ',') {
          final second = argAt(src, (arg[1] as int) + 1);
          if (routeRe.hasMatch(second[0] as String)) arg = second;
        }
        final line = '\n'.allMatches(src.substring(0, m.start)).length + 1;
        final site = '$path:$line';
        // A ternary can name two routes in one push; both have to arrive.
        final names = routeRe
            .allMatches(arg[0] as String)
            .map(keyOf)
            .toSet();
        if (names.isEmpty) {
          unanalyzable.add(site);
        } else {
          for (final n in names) {
            (pushed[n] ??= <String>{}).add(site);
          }
        }
      }
    });
    return {'pushed': pushed, 'unanalyzable': unanalyzable};
  }

  Map<String, String> routeValues(String routesSource) => {
        for (final m in RegExp(r'static const String (\w+)\s*=\s*"([^"]*)"')
            .allMatches(routesSource))
          m.group(1)!: m.group(2)!
      };

  /// The route names the features own (`class FamilyRoutes`, `MomentRoutes`),
  /// keyed `Class.name` like the reader keys the pushes.
  Map<String, String> featureRouteValues(Map<String, String> sources) {
    final out = <String, String>{};
    final classRe = RegExp(r'\bclass\s+(\w+Routes)\b');
    final constRe = RegExp(r'static const String (\w+)\s*=\s*"([^"]*)"');
    sources.forEach((path, src) {
      if (path.endsWith(routesPath)) return;
      final cls = classRe.firstMatch(src)?.group(1);
      if (cls == null) return;
      for (final m in constRe.allMatches(src)) {
        out['$cls.${m.group(1)}'] = m.group(2)!;
      }
    });
    return out;
  }

  /// Does a real, registered module produce a route for [routeValue]?
  ///
  /// A module that matches the name and then throws while unpacking arguments
  /// (`settings.arguments as SendCodeParameter` with none passed) has still
  /// claimed the name. That is a caller passing the wrong payload - a
  /// different bug from "nothing handles this at all", and the guard must not
  /// merge the two.
  bool reachesAModule(String routeValue, List<FeatureModule> modules) {
    // A route that reads its argument (an id) answers null to a bare probe, as
    // it would to a push without one; the probe is repeated with an int so a
    // handler that needs an argument is not mistaken for a missing one.
    final probes = [
      RouteSettings(name: routeValue),
      RouteSettings(name: routeValue, arguments: 1),
    ];
    for (final settings in probes) {
      for (final module in modules) {
        try {
          if (module.generateRoute(settings) != null) return true;
        } catch (_) {
          return true;
        }
      }
    }
    return false;
  }

  // The bug that shipped.
  test('regression: the VIP notification push that shipped is reported', () {
    // The call site as it was, and the constant as it was declared beside the
    // live one.
    const shippedSource = 'switch (type) {\n'
        '  case notificationKeyVips:\n'
        '    nav.pushNamed(Routes.vipPage);\n'
        '    break;\n'
        '  case notificationKeySystemMsg:\n'
        '    nav.pushNamed(Routes.emailLogin);\n'
        '    break;\n'
        '}\n';
    const shippedRoutes = 'class Routes {\n'
        '  static const String vipPage = "/vip_page";\n'
        '  static const String vipScreen = "/vip_screen";\n'
        '  static const String emailLogin = "/email_login";\n'
        '}\n';

    final found = collectPushes({
      'lib/src/core/services/notification/notification_service.dart':
          shippedSource
    });
    final pushed = found['pushed'] as Map<String, Set<String>>;
    expect(pushed.keys, contains('vipPage'),
        reason: 'the reader has to see the push before it can judge it');
    expect(pushed['vipPage'],
        contains('lib/src/core/services/notification/notification_service.dart:3'),
        reason: 'and it has to name the line, or the report is unusable');

    final values = routeValues(shippedRoutes);
    final broken = pushed.keys
        .where((n) => !reachesAModule(values[n]!, appModules))
        .toList();

    // Judged against the live app: no registered module answers "/vip_page",
    // while "/email_login", pushed two lines away, arrives.
    expect(broken, ['vipPage'],
        reason: 'the guard must single out the VIP push and nothing else');
    expect(reachesAModule('/email_login', appModules), isTrue,
        reason: 'the screen it was meant to open was always reachable, which '
            'is what made the dead constant beside it look right');
  });

  test('a route handler in an unregistered module does not count as reachable',
      () {
    // The other way this fails silently: the case is written, reviewed and
    // merged, but the module never reaches lib/src/app_modules.dart. Nothing
    // in the source says so - only the runtime list does.
    final unregistered = _StrandedModule();
    expect(unregistered.generateRoute(const RouteSettings(name: '/stranded')),
        isNotNull,
        reason: 'the handler itself is correct, which is the trap');
    expect(reachesAModule('/stranded', appModules), isFalse,
        reason: 'and it is still a dead end, because RouteGenerator only ever '
            'walks appModules');
    expect(reachesAModule('/stranded', [...appModules, unregistered]), isTrue);
  });

  /// The whole judgement in one place: read the sources, resolve every pushed
  /// name against the live registry, and hand back what does not arrive. The
  /// live guard and the mutation test below run this same function, so the
  /// mutation test is proof about the guard that actually runs.
  Map<String, Set<String>> findBroken(
      Map<String, String> sources, Map<String, String> values,
      {List<FeatureModule>? modules}) {
    final registry = modules ?? appModules;
    final pushed =
        collectPushes(sources)['pushed'] as Map<String, Set<String>>;
    final broken = <String, Set<String>>{};
    for (final entry in pushed.entries) {
      final name = entry.key;
      if (handledByRouterItself.contains(name)) continue;
      final value = values[name];
      if (value == null) continue; // would not compile; nothing to add here.
      if (reachesAModule(value, registry)) continue;
      broken[name] = entry.value;
    }
    return broken;
  }

  Map<String, String> liveSources() => {
        for (final f in dartFiles('lib/src')) posix(f.path): f.readAsStringSync()
      };

  // Proof that the reader sees the shapes this app actually pushes with. Every
  // sample below is copied from a live call site; a reader that missed any one
  // of them would pass the live guard while leaving that whole syntax
  // unchecked - which is how a test starts counting names instead of checking
  // arrivals.
  test('the reader sees every push syntax the app actually uses', () {
    const samples = <String, String>{
      'context extension': 'context.pushNamedRoute(Routes.editProfile);',
      'navigator state': 'nav.pushNamed(Routes.editProfile);',
      'navigator with context arg':
          'Navigator.pushNamed(context, Routes.editProfile, arguments: p);',
      'replacement':
          'context.pushReplacementNamedRoute(Routes.editProfile);',
      'remove until':
          'event.context.pushNamedAndRemoveUntil(Routes.editProfile);',
      'wrapped over lines':
          'Navigator.of(context)\n  .pushNamed(\n    Routes.editProfile,\n'
              '    arguments: 1,\n  );',
    };
    samples.forEach((label, code) {
      final pushed =
          collectPushes({'a.dart': code})['pushed'] as Map<String, Set<String>>;
      expect(pushed.keys, contains('editProfile'), reason: 'missed: $label');
    });

    // Both arms of a ternary push, as in a screen opener that picks between two routes.
    final ternary = collectPushes({
      'a.dart': 'Navigator.pushNamed(\n  context,\n'
          '  request.isDetail ? Routes.detailScreen : Routes.listScreen,\n'
          '  arguments: p,\n);'
    })['pushed'] as Map<String, Set<String>>;
    expect(ternary.keys, containsAll(['detailScreen', 'listScreen']));

    // And it does not invent pushes out of prose or dead code - a guard that
    // cries wolf gets a ledger entry and stops guarding.
    final noise = collectPushes({
      'a.dart': '// context.pushNamedRoute(Routes.dataScreen);\n'
          '/* nav.pushNamed(Routes.dataScreen); */\n'
          'final s = "call pushNamed(Routes.dataScreen) here";\n'
          'route.settings.name == Routes.livesPage;\n'
          'context.popUntilRoute(Routes.livesPage);'
    })['pushed'] as Map<String, Set<String>>;
    expect(noise, isEmpty);
  });

  // Proof the live guard fails when it should, against the real tree.
  test('mutation: a push to a route only an unregistered module answers is caught', () {
    final values = {
      ...routeValues(File(routesPath).readAsStringSync()),
      ...featureRouteValues(liveSources()),
      // a route name that only the stranded module (never listed in appModules) answers: no feature code is named here
      'DeadRoutes.stranded': '/stranded',
    };
    // A file of the base, so the mutation exists in a base-only tree too.
    const victim = 'lib/src/core/base/places.dart';

    final sources = liveSources();
    expect(sources.containsKey(victim), isTrue,
        reason: 'the file this mutation edits moved; point it at another base file');

    expect(reachesAModule(values['DeadRoutes.stranded']!, appModules), isFalse);

    final lineCount = '\n'.allMatches(sources[victim]!).length + 1;
    sources[victim] = '${sources[victim]!}\n'
        'void _oops(BuildContext context) {\n'
        '  context.pushNamedRoute(DeadRoutes.stranded);\n}\n';

    final broken = findBroken(sources, values);
    expect(broken.keys, contains('DeadRoutes.stranded'));
    expect(broken['DeadRoutes.stranded'], contains('$victim:${lineCount + 2}'),
        reason: 'the report has to name the file and the line, or nobody can act on it');

    // The same push is fine once the module that answers it is registered.
    expect(findBroken(sources, values, modules: [...appModules, _StrandedModule()]).keys, isNot(contains('DeadRoutes.stranded')));
    // Same sources, mutation removed: silent again.
    expect(findBroken(liveSources(), values).keys, isNot(contains('DeadRoutes.stranded')));
  });

  // The live guard.
  test('every route pushed anywhere in the app reaches a registered module',
      () {
    // a feature that is off keeps its files: its module answers nothing, and nothing opens its pages to push from them
    final off = switchedOff();
    final sources = liveSources()..removeWhere((path, _) => off(path));
    final values = {
      ...routeValues(File(routesPath).readAsStringSync()),
      ...featureRouteValues(liveSources()),
    };
    final found = collectPushes(sources);
    final pushed = found['pushed'] as Map<String, Set<String>>;
    final unanalyzable = found['unanalyzable'] as List<String>;

    final broken = findBroken(sources, values)
      ..removeWhere((name, _) => knownBrokenPushes.containsKey(name))
      ..removeWhere((name, sites) {
        final scope = ArchScope.fromEnvironment();
        if (scope.isAll || sites.any(scope.inScope)) return false;
        scope.mine(['Routes.$name: ${sites.join(', ')}'], subject: (_) => sites.first);
        return true;
      });

    final report = broken.entries
        .map((e) => '  Routes.${e.key} ("${values[e.key] ?? '?'}")\n'
            '      ${e.value.join('\n      ')}')
        .join('\n');
    expect(
      broken,
      isEmpty,
      reason: 'Pushed, but no module in appModules returns a route for them, '
          'so the app renders its "not found" screen instead. Point the push '
          'at the route that exists, or handle it in a registered module:\n'
          '$report',
    );

    // A ledger entry that got fixed has to go, or it silences the next one.
    final revived = knownBrokenPushes.keys
        .where((n) =>
            !pushed.containsKey(n) ||
            (values[n] != null && reachesAModule(values[n]!, appModules)))
        .toList()
      ..sort();
    expect(revived, isEmpty,
        reason: 'These arrive now (or are no longer pushed). Drop them from '
            'knownBrokenPushes so the guard covers them again: $revived');

    // And the blind spots stay listed, and stay few.
    // Counted per file: the line numbers drift whenever somebody edits the file.
    Map<String, int> perFile(Iterable<String> sites) {
      final out = <String, int>{};
      for (final s in sites) {
        final file = s.substring(0, s.lastIndexOf(':'));
        out[file] = (out[file] ?? 0) + 1;
      }
      return out;
    }

    final listed = perFile(unanalyzablePushSites);
    final seen = perFile(unanalyzable);
    final newBlindSpots = [
      for (final e in seen.entries)
        if (e.value > (listed[e.key] ?? 0)) '${e.key} (${e.value} sites, ${listed[e.key] ?? 0} listed)',
    ]..sort();
    expect(
      ArchScope.fromEnvironment().mine(newBlindSpots),
      isEmpty,
      reason: 'These push a route name this guard cannot read statically, so '
          'nothing checks where they land. Push a Routes.x constant, or add '
          'the site to unanalyzablePushSites with the reason it is safe:\n'
          '${newBlindSpots.join('\n')}',
    );
    // A listed file that is not in this tree (its feature is not installed) is not "gone": the base alone has fewer files than the whole app.
    final goneBlindSpots = [
      for (final e in listed.entries)
        if (sources.containsKey(e.key) && e.value > (seen[e.key] ?? 0)) '${e.key} (${e.value} listed, ${seen[e.key] ?? 0} sites)',
    ]..sort();
    expect(ArchScope.fromEnvironment().mine(goneBlindSpots), isEmpty,
        reason: 'Listed as unreadable, but no longer there. '
            'Refresh unanalyzablePushSites: $goneBlindSpots');
  });

  test('no route is handled by a module that is not in appModules', () {
    final registered = appModules.map((m) => m.runtimeType.toString()).toSet();

    final stranded = <String, String>{};
    for (final f in dartFiles('lib/src')) {
      final path = posix(f.path);
      if (path.endsWith(routerPath)) continue;
      final src = stripCommentsAndStrings(f.readAsStringSync());
      if (!RegExp(r'case\s+Routes\.\w+\s*:').hasMatch(src)) continue;
      final cls = RegExp(r'class\s+(\w+)\s+(?:with\s+[\w,\s]+?\s+)?implements\s+FeatureModule')
          .firstMatch(src)
          ?.group(1);
      if (cls == null) {
        stranded[path] = 'handles routes but is not a FeatureModule at all';
      } else if (!registered.contains(cls)) {
        stranded[path] = '$cls is not listed in appModules';
      }
    }

    stranded.removeWhere((path, why) {
      final scope = ArchScope.fromEnvironment();
      if (scope.isAll || scope.inScope(path)) return false;
      scope.mine(['$path: $why']);
      return true;
    });
    expect(
      stranded,
      isEmpty,
      reason: 'A case Routes.x here is dead code: RouteGenerator only walks '
          'the modules in lib/src/app_modules.dart, so these routes fall '
          'through to the "not found" screen with the handler sitting right '
          'there:\n'
          '${stranded.entries.map((e) => '  ${e.key} - ${e.value}').join('\n')}',
    );
  });

  test('the router handles nothing outside appModules beyond its ledger', () {
    final src = stripCommentsAndStrings(File(routerPath).readAsStringSync());
    final cases = RegExp(r'case\s+Routes\.(\w+)\s*:')
        .allMatches(src)
        .map((m) => m.group(1)!)
        .toSet();
    expect(cases, handledByRouterItself,
        reason: 'RouteGenerator grew (or lost) a case of its own. Routes it '
            'answers directly bypass the module registry, so this guard has '
            'to know about them.');
  });
}

/// A module written correctly and never registered - the second silent
/// failure this guard exists for.
class _StrandedModule implements FeatureModule {
  @override
  void registerDependencies(Object di) {}

  @override
  Route<dynamic>? generateRoute(RouteSettings settings) {
    if (settings.name != '/stranded') return null;
    return PageRouteBuilder<void>(
      settings: settings,
      pageBuilder: (_, __, ___) => const SizedBox.shrink(),
    );
  }
}
