import 'package:flutter/foundation.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/stream_composer_gate.dart';

void main() {
  tearDown(StreamComposerLocks.clear);

  test('with no lock registered only the kit gate and the chat ban close it', () {
    final banned = ValueNotifier<bool>(false);
    expect(streamComposerGate(null, banned)(), isTrue);
    expect(streamComposerGate(() => true, banned)(), isTrue);
    expect(streamComposerGate(() => false, banned)(), isFalse);
    banned.value = true;
    expect(streamComposerGate(null, banned)(), isFalse);
  });

  test('a registered write restriction closes it while it is on, and follows its changes; clear opens it', () {
    final write = ValueNotifier<bool>(false);
    final banned = ValueNotifier<bool>(false);
    StreamComposerLocks.provide(writeLocked: write);
    final gate = streamComposerGate(null, banned);
    expect(gate(), isTrue);
    write.value = true;
    expect(gate(), isFalse);
    StreamComposerLocks.clear();
    expect(gate(), isTrue);
  });
}
