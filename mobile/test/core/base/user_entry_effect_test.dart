import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/user_entry_effect.dart';

void main() {
  tearDown(UserEntryEffect.clear);

  test('nobody provides: an entrance plays nothing and does not throw', () {
    expect(() => UserEntryEffect.play({'messageContent': {'id': 1}}), returnsNormally);
  });

  test('after provide the message reaches the player as it came; registering again replaces it; clear stops it', () {
    final first = <Map<String, dynamic>>[];
    final second = <Map<String, dynamic>>[];
    final message = {'messageContent': {'id': 1}};

    UserEntryEffect.provide(first.add);
    UserEntryEffect.play(message);
    expect(first, [message]);

    UserEntryEffect.provide(second.add);
    UserEntryEffect.play(message);
    expect(first, hasLength(1));
    expect(second, [message]);

    UserEntryEffect.clear();
    UserEntryEffect.play(message);
    expect(second, hasLength(1));
  });
}
