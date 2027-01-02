import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/features/family/family_assets.dart';

/// The families name no other feature and carry their own images: nothing under `features/family` imports a feature that is not part of
/// the base (the app's login, home, profile, wallet, notifications and support), the images only they draw are listed by the feature
/// (not by the base), and each of them is a real file in `assets/`.
void main() {
  final root = Directory('lib/src/features/family');

  test('no file of the family feature imports a feature outside the base', () {
    final other = RegExp(r"""import\s+['"]package:general/src/features/(?!family/|auth/|home/|profile/|wallet/|notification|support/|switch_account/)""");
    final offenders = <String>[
      for (final f in root.listSync(recursive: true).whereType<File>().where((f) => f.path.endsWith('.dart')))
        if (other.hasMatch(f.readAsStringSync())) f.path,
    ];
    expect(offenders, isEmpty);
  });

  test('the create intro promises nothing the server does not keep (no return rate, no daily sign in, no member ceiling)', () {
    final strings = File('lib/src/features/family/family_strings.dart').readAsStringSync();
    final body = File('lib/src/features/family/presentation/create_family/view/components/create_family_body.dart').readAsStringSync();
    for (final promise in ['rateOfReturn', 'dailySignin', 'familyMemberDescription']) {
      expect(strings.contains(promise), isFalse, reason: '$promise is a promise no code keeps');
      expect(body.contains(promise), isFalse);
    }
  });

  test('the images the families draw are the feature own and exist on disk', () {
    final all = <String>[
      FamilyAssets.familyIcon,
      FamilyAssets.emptyFamily,
      FamilyAssets.camera,
      FamilyAssets.coin1,
      FamilyAssets.coin2,
      FamilyAssets.coin3,
    ];
    for (final p in all) {
      expect(File(p).existsSync(), isTrue, reason: '$p is missing from assets/');
    }
    for (final f in root.listSync(recursive: true).whereType<File>().where((f) => f.path.endsWith('.dart'))) {
      expect(
        RegExp(r'^[^/\r\n]*AssetsManager\.(family\w*|emptyFamily)\b', multiLine: true).hasMatch(f.readAsStringSync()),
        isFalse,
        reason: '${f.path} reads a family image from the base list',
      );
    }
  });

  test('the dead rank header widget is gone and the page no longer parts it', () {
    expect(File('lib/src/features/family/presentation/family_rank/view/components/header_body.dart').existsSync(), isFalse);
    expect(File('lib/src/features/family/presentation/family_rank/view/family_rank_page.dart').readAsStringSync(),
        isNot(contains('components/header_body.dart')));
  });
}
