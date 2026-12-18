import 'package:flutter_local_notifications/flutter_local_notifications.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/notification_clearing.dart';
import 'package:general/src/core/services/notification/notification_service.dart';

/// The shade can be cleared by a push's tag (a feature clears a conversation's
/// notifications when the screen opens).
void main() {
  tearDown(NotificationClearing.clear);

  test('cancelMatching cancels exactly the notifications under that tag, by id', () async {
    final cancelled = <String>[];
    final count = await NotificationService.cancelMatching(
      tag: 'chat:7',
      active: () async => [
        const ActiveNotification(id: 1, tag: 'chat:7'),
        const ActiveNotification(id: 2, tag: 'chat:8'),
        const ActiveNotification(id: 3),
        const ActiveNotification(id: 4, tag: 'chat:7'),
      ],
      cancel: (id, tag) async => cancelled.add('$id/$tag'),
    );
    expect(count, 2);
    expect(cancelled, ['1/chat:7', '4/chat:7']);
  });

  test('the port reaches the provided canceller, trims the tag, ignores blanks, and never throws', () async {
    final asked = <String>[];
    NotificationClearing.provide((tag) async => asked.add(tag));
    await NotificationClearing.cancelByTag(' chat:7 ');
    await NotificationClearing.cancelByTag('  ');
    expect(asked, ['chat:7']);

    NotificationClearing.provide((tag) async => throw StateError('shade unavailable'));
    await NotificationClearing.cancelByTag('chat:7');
    NotificationClearing.clear();
    await NotificationClearing.cancelByTag('chat:7');
  });
}
