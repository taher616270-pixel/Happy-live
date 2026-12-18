import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/services/auth_service.dart';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  test('a path nobody listed stays closed to a signed-out visitor', () {
    expect(AuthService().canMakeRequest('/my-data'), isFalse);
  });

  group('LanguageCatalog', () {
    tearDown(() => LanguageCatalog.setForTest(null));

    test('a delta edits the stored texts, a full bundle replaces them', () {
      final stored = {'a': '1', 'b': '2'};
      final delta = LanguageBundles.applyAnswer(stored, {
        'version': 5,
        'full': false,
        'set': {'b': '22', 'c': '3'},
        'removed': ['a'],
      })!;
      expect(delta.version, 5);
      expect(delta.strings, {'b': '22', 'c': '3'});
      expect(stored, {'a': '1', 'b': '2'}, reason: 'the stored map is not mutated');
      final full = LanguageBundles.applyAnswer(stored, {
        'version': 6,
        'full': true,
        'strings': {'z': '9'},
      })!;
      expect(full.strings, {'z': '9'});
      expect(LanguageBundles.applyAnswer(null, {'version': 5, 'full': false}), isNull);
      expect(LanguageBundles.applyAnswer(stored, 'x'), isNull);
    });

  });
}
