// The typed invitation code travels as ONE query value. It was pasted into the URL as it is, so a code with a `&` started another parameter
// (`12&x=1` asked for the code `12`, and for an `x` nobody reads) and a `#` cut the rest of the URL off as a fragment: the request the user sent
// was not the code he typed. The server only reads `code`, so nothing could be injected, but the wrong person could be named.
//
// Mutation: build the URL with the bare `$code` again and the two tests with a `&` or a `#` in the code fail.

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/features/invitation/invitation_end_points.dart';

void main() {
  test('a code with a & or a # or a space is one value of the query, not another parameter or a fragment', () {
    for (final code in ['12&x=1', '12#34', 'a b', '12&code=99', '%41', 'x=y']) {
      final uri = Uri.parse(InvitationEndPoints.addInvitationCode(code));

      expect(uri.queryParametersAll.keys.toList(), ['code'], reason: 'the code "$code" started another parameter');
      expect(uri.queryParameters['code'], code, reason: 'the server must read exactly what was typed');
      expect(uri.hasFragment, isFalse, reason: 'the code "$code" cut the URL at a #');
    }
  });

  test('a plain numeric code is the URL it always was', () {
    expect(InvitationEndPoints.addInvitationCode('7123456'), endsWith('/api/add-code-invitation?code=7123456'));
  });
}
