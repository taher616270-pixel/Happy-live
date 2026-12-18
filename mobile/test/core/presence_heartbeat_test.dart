import 'package:fake_async/fake_async.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/utils/presence_heartbeat.dart';

void main() {
  late int beats;
  late bool token;
  late int? reply;

  setUp(() {
    beats = 0;
    token = true;
    reply = null;
    PresenceHeartbeat.configureForTest(
      send: () async {
        beats++;
        return reply;
      },
      hasToken: () => token,
    );
  });
  tearDown(PresenceHeartbeat.resetForTest);

  test('resumed beats at once, then every 60s; paused stops it', () {
    fakeAsync((t) {
      PresenceHeartbeat.onLifecycle(AppLifecycleState.resumed);
      t.flushMicrotasks();
      expect(beats, 1);
      t.elapse(const Duration(seconds: 59));
      expect(beats, 1);
      t.elapse(const Duration(seconds: 1));
      expect(beats, 2);
      t.elapse(const Duration(seconds: 120));
      expect(beats, 4);

      PresenceHeartbeat.onLifecycle(AppLifecycleState.paused);
      t.elapse(const Duration(minutes: 10));
      expect(beats, 4);
      expect(PresenceHeartbeat.isRunning, isFalse);

      PresenceHeartbeat.onLifecycle(AppLifecycleState.resumed);
      t.flushMicrotasks();
      expect(beats, 5);
    });
  });

  test('inactive does not stop it (iOS control centre)', () {
    fakeAsync((t) {
      PresenceHeartbeat.onLifecycle(AppLifecycleState.resumed);
      t.flushMicrotasks();
      PresenceHeartbeat.onLifecycle(AppLifecycleState.inactive);
      t.elapse(const Duration(seconds: 60));
      expect(beats, 2);
    });
  });

  test('the server interval replaces 60s; absurd values are ignored', () {
    fakeAsync((t) {
      reply = 20;
      PresenceHeartbeat.onLifecycle(AppLifecycleState.resumed);
      t.flushMicrotasks();
      t.elapse(const Duration(seconds: 60));
      expect(beats, 1 + 3);
      reply = 999999;
      t.elapse(const Duration(seconds: 20));
      t.flushMicrotasks();
      t.elapse(const Duration(seconds: 20));
      expect(beats, 6);
    });
  });

  test('signed out sends nothing but picks up after login', () {
    fakeAsync((t) {
      token = false;
      PresenceHeartbeat.onLifecycle(AppLifecycleState.resumed);
      t.elapse(const Duration(seconds: 130));
      expect(beats, 0);
      token = true;
      t.elapse(const Duration(seconds: 60));
      expect(beats, 1);
    });
  });

  test('going to the background while a beat is in flight does not re-arm', () {
    fakeAsync((t) {
      PresenceHeartbeat.onLifecycle(AppLifecycleState.resumed);
      PresenceHeartbeat.onLifecycle(AppLifecycleState.paused);
      t.elapse(const Duration(minutes: 5));
      expect(beats, lessThanOrEqualTo(1));
    });
  });
}
