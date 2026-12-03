import 'package:general/src/core/utils/cache/hive_manager.dart';
import 'package:general/src/core/utils/cache/keys_manager.dart';

/// Whether the user has already been through the onboarding. Same box and key
/// the base used, so devices that already passed it do not see it again.
abstract final class OnboardingStore {
  static const String _key = "is_skipped_on_boarding";

  static bool get isDone =>
      HiveManager().getData<bool>(KeysManager.USER_BOX, _key) ?? false;

  static Future<void> markDone() =>
      HiveManager().saveData<bool>(KeysManager.USER_BOX, _key, true);
}
