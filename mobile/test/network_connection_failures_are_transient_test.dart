// A request that never got an answer is a connection failure, not an unexpected
// error: the splash retries the app-check only for failures a second try can
// fix, so a handshake that dropped or a socket closed before the headers came
// must read as "no connection" and be retried, not shown as the refresh screen.

import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/auth/presentation/splash/config_app/config_app_bloc.dart';

DioException unknown(Object cause) => DioException(
      requestOptions: RequestOptions(path: '/config/app-check'),
      type: DioExceptionType.unknown,
      error: cause,
    );

void main() {
  group('a failure with no answer from the server', () {
    final causes = <String, Object>{
      'a socket error': const SocketException('Failed host lookup'),
      'a TLS handshake that dropped': const HandshakeException('Connection terminated during handshake'),
      'a connection closed before the headers': const HttpException('Connection closed before full header was received'),
      'a TLS error': const TlsException('bad record'),
    };

    causes.forEach((name, cause) {
      test('$name is a connection failure the splash retries', () {
        final e = NetworkExceptions.getDioException(unknown(cause));
        expect(e, isA<NoInternetConnection>());
        expect(isTransientConfigFailure(e), isTrue);
      });
    });

  });
}
