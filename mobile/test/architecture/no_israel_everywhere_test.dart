import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/excluded_regions.dart';

/// Israel is not a country anywhere in the app, Palestine is. One filter ([isExcludedRegion]); every place that lists countries,
/// picks one or draws a flag has to pass through it. A new picker, flag or country list that skips it fails here. The base holds the filter and this scan; the
/// features that own a picker or a flag are scanned by it when they are in the tree (their own repos hold their widget tests).
List<File> _dartFiles() => Directory('lib')
    .listSync(recursive: true)
    .whereType<File>()
    .where((f) => f.path.endsWith('.dart'))
    .toList();

String _norm(String p) => p.split(String.fromCharCode(92)).join('/');

void main() {
  test('the filter drops Israel by iso, by name in any language and by dial code, and keeps Palestine', () {
    expect(isExcludedRegion(iso: 'IL'), isTrue);
    expect(isExcludedRegion(iso: 'il'), isTrue);
    expect(isExcludedRegion(iso: 'ISR'), isTrue);
    expect(isExcludedRegion(nameEn: 'Israel'), isTrue);
    expect(isExcludedRegion(name: 'إسرائيل'), isTrue);
    expect(isExcludedRegion(name: 'اسرائيل'), isTrue);
    expect(isExcludedRegion(phoneCode: '+972'), isTrue);
    expect(isExcludedRegion(iso: 'PS', name: 'فلسطين', nameEn: 'Palestine', phoneCode: '970'), isFalse);
    expect(isExcludedRegion(iso: 'EG', name: 'مصر', nameEn: 'Egypt', phoneCode: '20'), isFalse);
  });

  test('every showCountryPicker leaves the excluded countries out', () {
    for (final f in _dartFiles()) {
      final src = f.readAsStringSync();
      final calls = 'showCountryPicker('.allMatches(src).length;
      if (calls == 0) continue;
      final withExclude = RegExp(r'exclude:\s*(kExcludedPhoneCountries|kExcludedRegionIsos)').allMatches(src).length;
      expect(withExclude, calls, reason: '${f.path}: a country picker without the Israel exclusion');
    }
  });

  test('a country flag is drawn only through CountryFlagWidget, which filters', () {
    var users = 0;
    for (final f in _dartFiles()) {
      final path = _norm(f.path);
      final src = f.readAsStringSync();
      if (!src.contains('package:country_flags/')) continue;
      users++;
      expect(path, endsWith('personal_data/presentation/widgets/country_flag_widget.dart'),
          reason: '$path draws a CountryFlag itself, use CountryFlagWidget');
      expect(src, contains('isExcludedRegion('));
    }
    expect(users, lessThanOrEqualTo(1));
  });

  test('the country catalog from the server is filtered where it is parsed', () {
    // The profile feature (its own repo) parses the catalog; where it is present, its parser has to filter.
    final file = File('lib/src/features/profile/personal_data/data/country_remote_data_source.dart');
    if (!file.existsSync()) return;
    final text = file.readAsStringSync();
    expect(text, contains('CountryModel.fromJson'));
    expect(text, contains('isExcludedRegion('));
  });

  test('no list of countries in the code carries Israel', () {
    final israel = RegExp(r"""['"](IL|ISR|Israel|إسرائيل|اسرائيل)['"]""");
    for (final f in _dartFiles()) {
      final path = _norm(f.path);
      if (path.endsWith('core/base/excluded_regions.dart')) continue;
      expect(israel.hasMatch(f.readAsStringSync()), isFalse, reason: '$path names Israel');
    }
    expect(kExcludedRegionIsos, contains('IL'));
  });
}
