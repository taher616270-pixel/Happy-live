// The API's one error body {code, message, fields}: the app branches on `code`,
// shows `message` as the server worded it, and an answer in the old shape (no
// `code`) or a failure that never got an answer keeps working as before.

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

DioException failure(int status, Object? body) => DioException(
      requestOptions: RequestOptions(path: '/x'),
      type: DioExceptionType.badResponse,
      response: Response(
        requestOptions: RequestOptions(path: '/x'),
        statusCode: status,
        data: body,
      ),
    );

void main() {
  group('the API error shape', () {
    test('a validation failure carries code, message and per-field messages',
        () {
      final e = NetworkExceptions.getDioException(failure(422, {
        'success': false,
        'ok': false,
        'code': 'common.validation',
        'message': 'The email field is required, and the name too.',
        'fields': {
          'email': ['The email field is required.'],
          'name': ['The name field is required.'],
        },
        'data': null,
      }));

      expect(e, isA<UnprocessableEntity>());
      expect(e.serverCode, 'common.validation');
      expect(e.fields['email'], ['The email field is required.']);
      // Shown as the server worded it: commas intact.
      expect(NetworkExceptions.getErrorMessage(e),
          'The email field is required, and the name too.');
    });

  });

}
