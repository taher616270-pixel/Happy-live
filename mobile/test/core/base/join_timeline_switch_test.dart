import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/join_timeline_switch.dart';
import 'package:general/src/core/base/payload_keys.dart';
import 'package:general/src/core/index.dart';

void main() {
  late Directory tmp;

  setUpAll(() async {
    tmp = Directory.systemTemp.createTempSync('join_switch');
    Hive.init(tmp.path);
    await Hive.openBox(KeysManager.USER_BOX);
  });
  tearDownAll(() async {
    await Hive.close();
    tmp.deleteSync(recursive: true);
  });

  // Declared first on purpose: it reads the value nothing has written to yet.
  test('with no answer and nothing kept, it is off', () {
    expect(JoinTimelineSwitch.on, isFalse);
  });

  test('restore with nothing kept is off, even after it was on', () async {
    JoinTimelineSwitch.on = true;
    await Hive.box(KeysManager.USER_BOX).delete(JoinTimelineSwitch.key);
    JoinTimelineSwitch.restore();
    expect(JoinTimelineSwitch.on, isFalse);
  });

  test('restore puts back what the last answer kept', () async {
    await Hive.box(KeysManager.USER_BOX).put(JoinTimelineSwitch.key, true);
    JoinTimelineSwitch.on = false;
    JoinTimelineSwitch.restore();
    expect(JoinTimelineSwitch.on, isTrue);
  });

  test('apply(true) keeps the answer on the phone', () async {
    await Hive.box(KeysManager.USER_BOX).delete(JoinTimelineSwitch.key);
    JoinTimelineSwitch.apply(true);
    await Future<void>.delayed(Duration.zero);
    expect(Hive.box(KeysManager.USER_BOX).get(JoinTimelineSwitch.key), isTrue);
  });

  test('the key that is read is join_timeline', () {
    PayloadKeys.clear();
    JoinTimelineSwitch.on = false;
    JoinTimelineSwitch.register();
    expect(JoinTimelineSwitch.key, 'join_timeline');
    PayloadKeys.deliver({'join_timeline': true});
    expect(JoinTimelineSwitch.on, isTrue);
    PayloadKeys.deliver({'something_else': true});
    expect(JoinTimelineSwitch.on, isFalse);
    PayloadKeys.clear();
  });
}
