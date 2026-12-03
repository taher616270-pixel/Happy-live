import 'package:flutter/foundation.dart';
import 'package:general/src/core/utils/cache/keys_manager.dart';
import 'package:general/src/core/utils/cache/hive_manager.dart';

/// The viewer's choice to show the "famous gift" animation small or full size.
///
/// A device preference stored in Hive (see local_data.yaml), owned by the gift
/// feature: no other feature carries it. Read from the box the first time
/// anything asks, then kept in step with every write.
abstract final class GiftMinimizePref {
  static const String storeKey = 'minimize_gift';

  static final ValueNotifier<bool> minimized = ValueNotifier<bool>(
    HiveManager().getData<bool>(
            KeysManager.USER_BOX, storeKey) ??
        false,
  );

  static Future<void> toggle() async {
    final next = !minimized.value;
    await HiveManager().saveData<bool>(
      KeysManager.USER_BOX,
      storeKey,
      next,
    );
    minimized.value = next;
  }
}
