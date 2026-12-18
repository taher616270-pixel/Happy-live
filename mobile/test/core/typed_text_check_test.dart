import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/typed_text_check.dart';

/// The base question "may this text go?": the field reaches a filter that takes it, a filter that only answers the general text is asked that,
/// and with no filter installed every text goes.
void main() {
  setUp(() => Places.clearPlace(TypedTextCheck.place));
  tearDown(() => Places.clearPlace(TypedTextCheck.place));

  void register(Map<String, Object?> data) => Places.register(TypedTextCheck.place, PlaceEntry(id: 'word_filter', data: data));

  test('the field reaches allowsIn with the text', () {
    final asked = <String>[];
    register({
      'allowsIn': (String text, {String field = 'text'}) {
        asked.add('$field:$text');
        return true;
      },
    });
    TypedTextCheck.allows('hello', field: 'moment');
    TypedTextCheck.allows('hi', field: 'comment');
    expect(asked, ['moment:hello', 'comment:hi']);
  });

  test('without a field the general text is asked', () {
    String? seen;
    register({
      'allowsIn': (String text, {String field = 'text'}) {
        seen = field;
        return true;
      },
    });
    TypedTextCheck.allows('hello');
    expect(seen, 'text');
  });

  test('the answer of allowsIn is the answer', () {
    register({'allowsIn': (String text, {String field = 'text'}) => field != 'reel'});
    expect(TypedTextCheck.allows('x', field: 'reel'), isFalse);
    expect(TypedTextCheck.allows('x', field: 'name'), isTrue);
  });

  test('allowsIn wins over allows when both are there', () {
    var plain = 0;
    register({
      'allows': (String text) {
        plain++;
        return false;
      },
      'allowsIn': (String text, {String field = 'text'}) => true,
    });
    expect(TypedTextCheck.allows('x', field: 'moment'), isTrue);
    expect(plain, 0);
  });

  test('a filter that only has allows is asked allows, whatever the field', () {
    final asked = <String>[];
    register({
      'allows': (String text) {
        asked.add(text);
        return text != 'bad';
      },
    });
    expect(TypedTextCheck.allows('bad', field: 'moment'), isFalse);
    expect(TypedTextCheck.allows('ok', field: 'reel'), isTrue);
    expect(asked, ['bad', 'ok']);
  });

  test('the word filter is not installed: every text goes, with or without a field', () {
    expect(TypedTextCheck.allows('anything'), isTrue);
    expect(TypedTextCheck.allows('anything', field: 'comment'), isTrue);
  });

  test('a place entry that has neither: every text goes', () {
    register({'other': 1});
    expect(TypedTextCheck.allows('anything', field: 'name'), isTrue);
  });
}
