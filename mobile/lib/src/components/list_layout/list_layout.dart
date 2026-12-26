import 'package:flutter/foundation.dart' show ValueNotifier;
import 'package:general/src/core/base/payload_keys.dart';
import 'package:general/src/core/utils/cache/hive_manager.dart';
import 'package:general/src/core/utils/cache/keys_manager.dart';
import 'package:general/src/core/utils/methods.dart';

/// Grid or rows for the lists that offer both. The user's own choice is kept on the phone; the app-check answer's `is_show_grid_view`
/// seeds it the first time only, so a later answer never overrides what the user picked.
abstract final class ListLayout {
  const ListLayout._();

  static const String _serverKey = 'is_show_grid_view';
  // Only an explicit toggle is a user choice. The server seed used to be saved under the old key,
  // so a browser seeded while the panel said grid kept hiding the podium forever after the panel
  // switched back to rows; that seeded value is ignored now.
  static const String _boxKey = 'is_show_grid_view_user';

  static bool _isGrid = false;

  static bool get isGrid => _isGrid;

  /// The same value, listenable: the app-check answer can land after the
  /// list first built, and the layout must follow it without a reload.
  static final ValueNotifier<bool> isGridListenable = ValueNotifier(false);

  static void _set(bool value) {
    _isGrid = value;
    isGridListenable.value = value;
  }

  /// The feature that offers the choice calls this once from its module.
  static void listen() => PayloadKeys.listen(_serverKey, _apply, restore: _restore, owner: 'list_layout');

  static void _apply(dynamic raw) {
    final saved = HiveManager().getData<bool>(KeysManager.USER_BOX, _boxKey);
    final server = parseValue<bool>(raw, false);
    _set(saved ?? server);
  }

  static void _restore() {
    _set(HiveManager().getData<bool>(KeysManager.USER_BOX, _boxKey) ?? false);
  }

  /// The user picks the other layout.
  static void toggle() {
    _set(!_isGrid);
    HiveManager().saveData(KeysManager.USER_BOX, _boxKey, _isGrid);
  }
}
