import 'package:flutter/widgets.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/special_message.dart';

class _Fake implements SpecialMessage {
  final on = ValueNotifier<bool>(false);
  final sent = <String>[];

  @override
  ValueListenable<bool> get isEnabled => on;

  @override
  void enable() => on.value = true;

  @override
  void disable() => on.value = false;

  @override
  Future<String> fetchPrice() async => '5';

  @override
  void send({required String sessionId, required String message}) => sent.add('$sessionId:$message');

  @override
  void received(Map<String, dynamic> payload) {}

  @override
  Widget get rejectionListener => const SizedBox(key: Key('r'));
}

void main() {
  tearDown(SpecialMessages.clear);

  test('nobody provides: not available, off, unknown price, and nothing throws', () async {
    expect(SpecialMessages.available, isFalse);
    final m = SpecialMessages.current;
    expect(m.isEnabled.value, isFalse);
    m.enable();
    expect(m.isEnabled.value, isFalse);
    expect(await m.fetchPrice(), '');
    expect(() => m.send(sessionId: '1', message: 'x'), returnsNormally);
    expect(() => m.received({}), returnsNormally);
  });

  test('after provide the screens reach the provider; registering again replaces it; clear removes it', () async {
    final first = _Fake();
    SpecialMessages.provide(first);
    expect(SpecialMessages.available, isTrue);
    SpecialMessages.current.enable();
    expect(first.on.value, isTrue);
    SpecialMessages.current.send(sessionId: '9', message: 'hi');
    expect(first.sent, ['9:hi']);
    expect(await SpecialMessages.current.fetchPrice(), '5');

    final second = _Fake();
    SpecialMessages.provide(second);
    expect(SpecialMessages.current, same(second));

    SpecialMessages.clear();
    expect(SpecialMessages.available, isFalse);
  });
}
