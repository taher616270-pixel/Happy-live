// The device id is read from the platform once: after a good read initDeviceId does not ask again (that read is a turn of the event
// loop, and it ran at every logout and account switch). A read that failed, answered nothing or answered a marker is not kept,
// so the next call asks again.
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  const channel = MethodChannel('com.di1shuai.flutter/platform_device_id');
  late List<Object?> answers;
  var reads = 0;

  setUp(() {
    DioFactory.forgetDeviceIdForTest();
    reads = 0;
    TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger.setMockMethodCallHandler(channel, (call) async {
      final answer = answers[reads.clamp(0, answers.length - 1)];
      reads++;
      if (answer is PlatformException) throw answer;
      return answer;
    });
  });

  tearDown(() {
    TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger.setMockMethodCallHandler(channel, null);
    DioFactory.forgetDeviceIdForTest();
  });

  test('a good read is kept: the next calls do not ask the platform again', () async {
    answers = ['device-1'];
    await DioFactory.initDeviceId();
    await DioFactory.initDeviceId();
    await DioFactory.initDeviceId();
    expect(reads, 1);
    expect(DioFactory.forTest().getDeviceId(), 'device-1');
  });

  test('a failed read is not kept: the next call asks again and keeps the good answer', () async {
    answers = [PlatformException(code: 'x'), 'device-2'];
    await DioFactory.initDeviceId();
    expect(DioFactory.forTest().getDeviceId(), isNull);
    await DioFactory.initDeviceId();
    await DioFactory.initDeviceId();
    expect(reads, 2);
    expect(DioFactory.forTest().getDeviceId(), 'device-2');
  });

  for (final empty in <Object?>[null, '', 'failed_to_get_deviceId']) {
    test('an answer that is no id (${empty == null ? 'null' : '"$empty"'}) is not kept', () async {
      answers = [empty, 'device-3'];
      await DioFactory.initDeviceId();
      expect(DioFactory.forTest().getDeviceId(), isNull);
      await DioFactory.initDeviceId();
      expect(reads, 2);
      expect(DioFactory.forTest().getDeviceId(), 'device-3');
    });
  }
}
