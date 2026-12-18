// "Signed in from another device" used to be the ONLY thing the intro page
// could say. It rendered that title for any argument it was handed and threw
// the argument's text away, so a ban announced itself as a stranger
// opening your account and the ban reason never reached anyone. Meanwhile a
// plain 401 — an expired or revoked token, which is what a long session
// produces — was routed through the same argument slot.
//
// These tests pin the separation: the alarming copy is reachable ONLY from the
// server's explicit 505 signal (CheckLatestToken.php:49).

import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

void main() {
  test('a 401 is mapped to an expiry and 505 to another device', () {
    final source =
        File('lib/src/core/network/dio_factory.dart').readAsStringSync();

    // The whole mapping is one ternary; assert it verbatim so a future edit
    // cannot quietly widen the alarming branch back to every auth failure.
    expect(
      source.replaceAll(RegExp(r'\s+'), ' '),
      contains(
        'notice: statusCode == 505 '
        '? SessionEndNotice( SessionEndReason.anotherDevice, '
        'detail: extractServerMessage(dioError.response?.data), '
        'title: notice?.title, '
        'body: notice?.body, ) '
        ': const SessionEndNotice(SessionEndReason.expired),',
      ),
    );
  });
}
