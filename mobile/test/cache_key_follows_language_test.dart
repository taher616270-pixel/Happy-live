import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

/// The server answers every GET in the language
/// named by `X-localization`, but the HTTP cache keyed entries by URL alone, so
/// a catalog cached in Arabic (countries: 24h, catalogs: 30min) kept rendering in
/// Arabic after the user switched the app to English.
void main() {
  final url = Uri.parse('https://example.test/api/countries');

  String key(String language, {String scope = 'u1'}) => DioFactory.cacheKeyFor(
        authScope: scope,
        url: url,
        headers: {'X-localization': language},
      );

  test('the same URL in two languages is two cache entries', () {
    expect(key('en'), isNot(key('ar')));
    expect(key('ar'), isNot(key('en')));
  });



}
