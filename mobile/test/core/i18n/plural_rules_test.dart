import 'dart:io';

import 'package:easy_localization/src/localization.dart' show Localization;
import 'package:easy_localization/src/translations.dart' show Translations;
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

const _coins = {
  'zero': 'no coins',
  'one': 'one coin',
  'two': 'two coins',
  'few': '{} coins few',
  'many': '{} coins many',
  'other': '{} coins other',
};

String _plural(String lang, num n) {
  Localization.load(
    Locale(lang),
    translations: Translations({'coins': _coins}),
    ignorePluralRules: AppLanguage.ignorePluralRules,
  );
  return Localization.instance.plural('coins', n);
}

void main() {
  test('the root passes the plural switch the app owns', () {
    final main = File('lib/main.dart').readAsStringSync();
    expect(main, contains('ignorePluralRules: AppLanguage.ignorePluralRules'));
  });

  test('Arabic picks few for 3 and many for 11 and 100 is other', () {
    expect(_plural('ar', 0), 'no coins');
    expect(_plural('ar', 1), 'one coin');
    expect(_plural('ar', 2), 'two coins');
    expect(_plural('ar', 3), '3 coins few');
    expect(_plural('ar', 10), '10 coins few');
    expect(_plural('ar', 11), '11 coins many');
    expect(_plural('ar', 99), '99 coins many');
    expect(_plural('ar', 100), '100 coins other');
  });

  test('English picks one for 1 and other for 2', () {
    expect(_plural('en', 1), 'one coin');
    expect(_plural('en', 2), '2 coins other');
    expect(_plural('en', 11), '11 coins other');
  });
}
