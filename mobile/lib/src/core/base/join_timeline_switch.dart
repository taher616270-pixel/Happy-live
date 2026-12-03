import 'package:general/src/core/base/payload_keys.dart';
import 'package:general/src/core/utils/cache/hive_manager.dart';
import 'package:general/src/core/utils/cache/keys_manager.dart';
import 'package:general/src/core/utils/methods.dart';

/// The panel's switch for the join timeline in a release build (app-check key `join_timeline`, off until the
/// server says on). It lives in the base so it is read before any feature is built; the last answer is kept on the phone
/// so the first join after a launch is measured too.
abstract final class JoinTimelineSwitch {
  const JoinTimelineSwitch._();

  static const String key = 'join_timeline';

  static bool on = false;

  static void register() => PayloadKeys.listen(key, apply, restore: restore);

  static void apply(dynamic raw) {
    on = parseValue<bool>(raw, false);
    HiveManager().saveData(KeysManager.USER_BOX, key, on);
  }

  static void restore() {
    on = HiveManager().getData<bool>(KeysManager.USER_BOX, key) ?? false;
  }
}
