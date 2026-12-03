import 'package:general/src/core/base/payload_keys.dart';
import 'package:general/src/core/utils/cache/hive_manager.dart';
import 'package:general/src/core/utils/cache/keys_manager.dart';
import 'package:general/src/core/utils/methods.dart';

/// A panel switch that rides the app-check answer as a plain boolean key and belongs to one feature
/// (`some_feature_status`...). The feature declares the flag, registers it with [listen] and
/// reads [value]; the base never sees the key. The last answer is kept on the phone (under [boxKey]) so a
/// launch that cannot reach the server still shows the same tabs.
class PayloadFlag {
  PayloadFlag(this.key, this.boxKey, {this.defaultValue = false, this.fallbackKey})
      : value = defaultValue;

  final String key;
  /// Where the last answer is kept on the phone; null = not kept (the flag starts from its default every launch).
  final String? boxKey;

  /// What an answer without the key means (an old server): off, unless the feature must not vanish.
  final bool defaultValue;

  /// A key whose value stands in when the answer has no [key] (a server from before one switch became two).
  final String? fallbackKey;

  bool value;

  /// [owner]: the feature that listens, when two features read the same key.
  void listen({Object? owner}) => PayloadKeys.listen(key, apply, restore: restore, owner: owner);

  void apply(dynamic raw) {
    final fallback = fallbackKey == null
        ? defaultValue
        : parseValue<bool>(PayloadKeys.lastAnswer(fallbackKey!), defaultValue);
    value = parseValue<bool>(raw, fallback);
    if (boxKey != null) HiveManager().saveData(KeysManager.USER_BOX, boxKey!, value);
  }

  void restore() {
    if (boxKey == null) return;
    value = HiveManager().getData<bool>(KeysManager.USER_BOX, boxKey!) ?? defaultValue;
  }
}
