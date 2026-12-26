import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

import 'arch_scope.dart';

const _rankingFile = 'lib/src/features/ranking/ranking_home_slots.dart';
const _profileFile = 'lib/src/features/profile/me_looks/me_colors.dart';
const _baseFile = 'lib/src/core/ui/app_tokens.dart';

void main() {
  late List<String> printed;
  late void Function(String) before;

  setUp(() {
    printed = [];
    before = ArchScope.log;
    ArchScope.log = printed.add;
  });
  tearDown(() => ArchScope.log = before);

  group('with CI_SELF_APP_ID=profile', () {
    final scope = ArchScope('profile', ownedComponents: {'person_look'});

    test('a finding in ranking does not sign profile, and it is printed with its feature', () {
      final mine = scope.mine(["$_rankingFile: 1 without iconKey (allowed 0)"]);
      expect(mine, isEmpty);
      expect(printed, ["DEPENDENCY FINDING (not profile): ranking: $_rankingFile: 1 without iconKey (allowed 0)"]);
    });

    test('a finding in profile signs profile and prints nothing', () {
      expect(scope.mine(['$_profileFile: 2 > 1']), ['$_profileFile: 2 > 1']);
      expect(printed, isEmpty);
    });

    test('a finding in the base signs profile, also in a folder of lib/src/features that belongs to the base', () {
      expect(scope.mine(['$_baseFile: 1 > 0', 'lib/src/features/auth/login.dart: 1 > 0', 'lib/main.dart: 3']), hasLength(3));
      expect(printed, isEmpty);
    });

    test('the group names of the i18n table and the zones of the network guard are read', () {
      expect(scope.mine(['component:word_filter: 5 > 0']), isEmpty);
      expect(printed, ['DEPENDENCY FINDING (not profile): component:word_filter: component:word_filter: 5 > 0']);
      expect(scope.mine(['feature:profile: 1 > 0', 'feature:ranking: 1 > 0']), ['feature:profile: 1 > 0']);
      expect(scope.mine(['features/ranking: dioFactory 3, baseline 2', 'features/profile: dioFactory 3, baseline 2', 'core: dioRaw 1']),
          ['features/profile: dioFactory 3, baseline 2', 'core: dioRaw 1']);
    });

    test('a component the feature carries (its feature.yaml) or that has its name is its own', () {
      expect(scope.mine(['component:person_look: 1 > 0', 'lib/src/components/person_look/a.dart: x', 'component:profile: 1 > 0']), hasLength(3));
      expect(scope.mine(['lib/src/components/word_filter/a.dart: x']), isEmpty);
    });

    test('a finding with its path on a later line (a folder, then its lines) is read from the path', () {
      expect(scope.mine(['ranking: 3 > 0\n  features/ranking/a.dart:1  Colors.red']), isEmpty);
      expect(scope.mine(['profile: 3 > 0\n  features/profile/a.dart:1  Colors.red']), hasLength(1));
      expect(scope.mine(['core: 3 > 0\n  core/ui/a.dart:1  Colors.red']), hasLength(1));
    });

    test('a Windows path is read like a posix one, and a name that only ends like features/ is not a feature', () {
      expect(scope.mine([r'lib\src\features\ranking\a.dart: 1']), isEmpty);
      expect(scope.mine(['lib/src/my_features/ranking/a.dart: 1', 'lib/src/core/features/x.dart: 1']), hasLength(1));
    });

    test('the subject can be read from a part of the finding', () {
      final out = scope.mine(['ranking: intl  <-  a.dart', 'profile: intl  <-  b.dart'], subject: (f) => 'feature:${f.split(':').first}');
      expect(out, ['profile: intl  <-  b.dart']);
      expect(printed.single, startsWith('DEPENDENCY FINDING (not profile): ranking: '));
    });
  });

  group('with no CI_SELF_APP_ID (the base run)', () {
    for (final id in <String?>[null, '', '  ']) {
      test('the scope is everything: ${id == null ? 'not set' : "'$id'"}', () {
        final scope = ArchScope(id);
        expect(scope.isAll, isTrue);
        final all = [_rankingFile, _profileFile, _baseFile, 'component:word_filter: 5 > 0'];
        expect(scope.mine(all), all);
        expect(printed, isEmpty);
      });
    }
  });

  test('both finding at once: ranking is out and profile is in, only under profile', () {
    const both = [_rankingFile, _profileFile];
    expect(ArchScope('profile').mine(both), [_profileFile]);
    expect(ArchScope(null).mine(both), both);
  });

  test('fromEnvironment reads CI_SELF_APP_ID', () {
    expect(ArchScope.fromEnvironment().self, (Platform.environment['CI_SELF_APP_ID'] ?? '').trim());
  });

  test('the base folders of lib/src/features are the roots of the base_names guard', () {
    final roots = RegExp(r"'lib/src/features/(\w+)'").allMatches(File('test/architecture/base_names_no_feature_ratchet_test.dart').readAsStringSync()).map((m) => m.group(1)!).toSet();
    expect(ArchScope.baseFeatureDirs, roots);
  });

  test('the red-line country guards never read CI_SELF_APP_ID: a mention in any feature signs every run', () {
    // the names are built from parts: the guard of the text scans this file too
    for (final f in ['no_isra' 'el_everywhere_test.dart', 'no_excluded_region_name_in_the_text_test.dart']) {
      final src = File('test/architecture/$f').readAsStringSync();
      expect(src.contains('arch_scope'), isFalse, reason: f);
      expect(src.contains('CI_SELF_APP_ID'), isFalse, reason: f);
      expect(src.contains('ArchScope'), isFalse, reason: f);
    }
  });

  group('with CI_SELF_APP_ID=chats,messages (a feature that carries two folders)', () {
    const chatsFile = 'lib/src/features/chats/chat_page.dart';
    const messagesFile = 'lib/src/features/messages/inbox.dart';
    final scope = ArchScope('chats,messages', ownedComponents: {});

    test('the files of both folders are the feature\'s, a file of a third folder is not', () {
      expect(scope.mine(['$chatsFile: 1 > 0', '$messagesFile: 1 > 0']), hasLength(2));
      expect(printed, isEmpty);
      expect(scope.mine(["$_rankingFile: 1 > 0"]), isEmpty);
      expect(printed, ['DEPENDENCY FINDING (not chats,messages): ranking: $_rankingFile: 1 > 0']);
    });

    test('the base and the names of the groups of both folders are still read', () {
      expect(scope.mine([_baseFile, 'feature:chats: 1', 'feature:messages: 1', 'features/ranking: 2']), [_baseFile, 'feature:chats: 1', 'feature:messages: 1']);
    });

    test('a name with no folder inside the list is red, with that name, also when it is not the first', () {
      bool has(String id) => id == 'chats' || id == 'messages';
      expect(scope.orphanProblem(exists: has), isNull);
      for (final list in ['chats,gifst', 'chats,messages,gifst', 'gifst,chats']) {
        final bad = ArchScope(list).orphanProblem(exists: has);
        expect(bad, isNotNull, reason: list);
        expect(bad, contains('CI_SELF_APP_ID=gifst'), reason: list);
        expect(bad, contains('lib/src/features/gifst/'), reason: list);
      }
    });

    test('spaces around a name and empty items are dropped: `chats,` is chats, `chats, messages` is chats,messages', () {
      expect(ArchScope('chats,').folders, ['chats']);
      expect(ArchScope(',chats,,').folders, ['chats']);
      expect(ArchScope('chats, messages').folders, ['chats', 'messages']);
      expect(ArchScope(' chats , messages ').self, 'chats,messages');
      expect(ArchScope('chats,chats').folders, ['chats']);
      expect(ArchScope('chats, messages').mine(['$messagesFile: 1']), ['$messagesFile: 1']);
      expect(ArchScope(',').isAll, isTrue);
      expect(ArchScope(', ,').orphanProblem(exists: (id) => false), isNull);
    });

    test('a record of the base that allows more than the feature has now is printed in its own run, and fails in the base run', () {
      const mine = 'feature:chats: raw_gap 0 < 6 (lower the baseline to 0)';
      const base = 'base: raw_gap 0 < 1 (lower the baseline to 0)';
      const other = 'feature:ranking: raw_gap 0 < 2 (lower the baseline to 0)';
      expect(scope.paidOff([mine, other]), isEmpty);
      expect(printed, ['DEPENDENCY FINDING (not chats,messages): ranking: $other', 'RECORD TO LOWER IN THE BASE (not a failure here): $mine']);
      expect(scope.paidOff([base]), [base], reason: 'a row of the base is the base\'s in every run');
      expect(ArchScope('').paidOff([mine, base, other]), [mine, base, other]);
    });

    test('a single id behaves as before', () {
      final one = ArchScope('chats', ownedComponents: {});
      expect(one.folders, ['chats']);
      expect(one.self, 'chats');
      expect(one.mine(['$chatsFile: 1', '$messagesFile: 1']), ['$chatsFile: 1']);
      expect(printed, ['DEPENDENCY FINDING (not chats): messages: $messagesFile: 1']);
    });

    test('the folders of the list carry their components (feature.yaml of each is read)', () {
      final dir = Directory.systemTemp.createTempSync('arch_scope_list_');
      final prev = Directory.current;
      try {
        for (final f in ['chats:a_comp', 'messages:b_comp']) {
          final parts = f.split(':');
          Directory('${dir.path}/lib/src/features/${parts[0]}').createSync(recursive: true);
          File('${dir.path}/lib/src/features/${parts[0]}/feature.yaml').writeAsStringSync('components: [${parts[1]}]\n');
        }
        Directory.current = dir;
        final s = ArchScope('chats,messages');
        expect(s.orphanProblem(), isNull);
        expect(s.mine(['component:a_comp: 1', 'component:b_comp: 1', 'component:other: 1']), ['component:a_comp: 1', 'component:b_comp: 1']);
      } finally {
        Directory.current = prev;
        dir.deleteSync(recursive: true);
      }
    });
  });

  group('an id that names no feature of the tree', () {
    test('CI_SELF_APP_ID of this run names a folder of lib/src/features (or is empty)', () {
      expect(ArchScope.fromEnvironment().orphanProblem(), isNull);
    });

    test('an id with no folder is red, with the id and the reason; an empty id and an id with a folder are not', () {
      bool none(String id) => false;
      bool all(String id) => true;
      final bad = ArchScope('gifst').orphanProblem(exists: none);
      expect(bad, isNotNull);
      expect(bad, contains('CI_SELF_APP_ID=gifst'));
      expect(bad, contains('lib/src/features/gifst/'));
      expect(ArchScope('gifts').orphanProblem(exists: all), isNull);
      expect(ArchScope(null).orphanProblem(exists: none), isNull);
      expect(ArchScope('  ').orphanProblem(exists: none), isNull);
    });

    test('the folder is looked up under lib/src/features/<id>/', () {
      expect(ArchScope('auth').orphanProblem(), isNull, reason: 'a base folder of the tree');
      expect(ArchScope('no_such_feature_zz').orphanProblem(), isNotNull);
    });
  });
}
