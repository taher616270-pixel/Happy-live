import 'package:general/src/core/base/nav_tab.dart';
import 'package:general/src/core/base/payload_keys.dart';
import 'package:general/src/core/base/slot_registry.dart';
import 'package:general/src/core/utils/cache/hive_manager.dart';
import 'package:general/src/core/utils/cache/keys_manager.dart';

/// A feature's offer to be the app's home: the screen the app opens on. The panel picks one (app-check `home_screen`); the base knows no
/// feature, it asks this registry. [id] is the server's word for the screen (one of the few the panel offers), [tabId] the
/// [NavTab] that opens it (a screen may open a tab whose id is another word). It does not move or reorder the bar: the home is
/// only the tab the app opens on.
class HomeScreenEntry implements SlotEntry {
  const HomeScreenEntry({required this.id, required this.order, required this.tabId, this.feature});

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;

  final String tabId;
}

final SlotRegistry<HomeScreenEntry> homeScreens = SlotRegistry<HomeScreenEntry>('home.screen');

/// Where the server's `home_screen.id` came from: a value the admin saved, the old `default_screen` mapped, the first registered screen
/// (nobody chose), or nothing.
enum HomeScreenSource { stored, legacy, first, none }

/// The panel's choice of home (app-check key `home_screen` = {id, source, available}), read before any feature is built. The last answer
/// stays on the phone so a launch that cannot reach the server opens as the last one did.
abstract final class HomeScreenSetting {
  const HomeScreenSetting._();

  static const String key = 'home_screen';
  static const String _idKey = 'home_screen_id';
  static const String _sourceKey = 'home_screen_source';

  static String? id;
  static HomeScreenSource source = HomeScreenSource.none;

  static void register() => PayloadKeys.listen(key, apply, restore: restore);

  /// An answer without the key (a server from before it) or with a malformed one reads as "no choice": the app opens as it always did.
  static void apply(dynamic raw) {
    final answer = raw is Map ? raw : const <dynamic, dynamic>{};
    final rawId = answer['id'];
    id = rawId is String && rawId.isNotEmpty ? rawId : null;
    source = _sourceOf(answer['source']);
    HiveManager().saveData(KeysManager.USER_BOX, _idKey, id ?? '');
    HiveManager().saveData(KeysManager.USER_BOX, _sourceKey, source.name);
  }

  static void restore() {
    final kept = HiveManager().getData<String>(KeysManager.USER_BOX, _idKey);
    id = kept == null || kept.isEmpty ? null : kept;
    source = _sourceOf(HiveManager().getData<String>(KeysManager.USER_BOX, _sourceKey));
  }

  static void reset() {
    id = null;
    source = HomeScreenSource.none;
  }

  static HomeScreenSource _sourceOf(dynamic raw) {
    for (final s in HomeScreenSource.values) {
      if (s.name == raw) return s;
    }
    return HomeScreenSource.none;
  }
}

/// The place in [bar] the app opens on. [legacy] is the old `default_screen` value (a tab id or a tab's `defaultScreenKey`).
/// In order: the panel's home when it was chosen (stored, or the old value the server mapped); the old value when it names a tab of the bar
/// (a client that stored `game` keeps opening on the games); the screen the server named when nobody chose; the first registered home
/// screen that is in the bar; the first tab of the bar. With nothing registered and no choice this is exactly [navStartIndexIn].
int homeStartIndexIn(List<NavTab> bar, String? legacy) {
  final chosen = HomeScreenSetting.source == HomeScreenSource.stored || HomeScreenSetting.source == HomeScreenSource.legacy;
  if (chosen) {
    final i = _indexOfScreen(bar, HomeScreenSetting.id);
    if (i >= 0) return i;
  }
  if (legacy != null && legacy.isNotEmpty) {
    final i = bar.indexWhere((t) => t.id == legacy || t.defaultScreenKey == legacy);
    if (i >= 0) return i;
  }
  if (!chosen) {
    final i = _indexOfScreen(bar, HomeScreenSetting.id);
    if (i >= 0) return i;
  }
  for (final e in homeScreens.visible()) {
    final i = bar.indexWhere((t) => t.id == e.tabId);
    if (i >= 0) return i;
  }
  return 0;
}

int _indexOfScreen(List<NavTab> bar, String? screenId) {
  if (screenId == null) return -1;
  for (final e in homeScreens.visible()) {
    if (e.id == screenId) return bar.indexWhere((t) => t.id == e.tabId);
  }
  return -1;
}
