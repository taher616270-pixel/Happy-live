import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/constants/end_points.dart';

void main() {
  test('the search asks for the typed text as one keyword, encoded, with no page', () {
    final url = EndPoints.search(keyword: 'a&b c#1');
    expect(Uri.parse(url).queryParameters, {'keywords': 'a&b c#1'});
  });
}
