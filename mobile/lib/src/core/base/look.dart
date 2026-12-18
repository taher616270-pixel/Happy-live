import 'package:flutter/foundation.dart';
import 'package:flutter/widgets.dart';

import 'package:general/src/core/base/slot_registry.dart';

/// One way of drawing a page, registered by the feature that owns the page.
///
/// A page that can look more than one way is a point: a text key the owning
/// feature defines (`<slug>.<page>`, the same string its `feature.json` declares under
/// `slots.theme_looks`). The feature registers one [LookRegistration] per way it can draw
/// the point (`look` is the id the server declares) and keeps its own plain drawing as the
/// default for when no look is chosen. The base knows no point and no look by name: it only
/// keeps which look of which point is chosen right now ([Look.chosen]) and hands the registered
/// value back ([Look.of]).
///
/// [value] is whatever the owner draws its point with (a widget builder, a spec of numbers):
/// the owner decides the type, and asks for it with the same type.
@immutable
class LookRegistration<T extends Object> implements SlotEntry {
  const LookRegistration({required this.point, required this.look, required this.value, this.requiresFeatures = const <String>[]});

  /// The page, as the owning feature names it.
  final String point;

  /// The way of drawing it, as the server declares it.
  final String look;

  final T value;

  /// The features (server keys, as in `feature:` of a tab) this look cannot be drawn without: the ones the server lists in
  /// `requires_features` of the look. Empty = it stands alone. The owner declares it where it registers the look, so no table elsewhere repeats it.
  final List<String> requiresFeatures;

  @override
  String get id => '$point#$look';

  @override
  int get order => 0;

  @override
  String? get feature => null;
}

/// Every look a feature registered, by point.
final SlotRegistry<LookRegistration> lookRegistry = SlotRegistry<LookRegistration>('look');

/// Which look is chosen for each point, and the registered value of it.
///
/// The chosen map arrives whole (the server's active theme) and replaces the old one in one
/// step, so a screen never sees half of a change. An unknown point, a look nobody registered (a
/// feature that is gone, an app older than the theme) or a closed gate all answer null, and the
/// owner draws its default.
abstract final class Look {
  const Look._();

  static final ValueNotifier<Map<String, String>> _chosen =
      ValueNotifier<Map<String, String>>(const <String, String>{});

  /// The chosen look id per point; listen to it to draw again when the active theme changes.
  static ValueListenable<Map<String, String>> get chosen => _chosen;

  /// Whether choosing is on at all. The feature that owns the theme answer sets it (its own
  /// server switch); with it closed every point draws its default. It is a question, not a
  /// listenable: whoever knows the answer may have changed calls [refreshGate].
  static bool Function() isOpen = _always;

  static bool _always() => true;

  static final ValueNotifier<int> _gateTick = ValueNotifier<int>(0);
  static bool? _lastGate;

  /// Asks the gate again and, when its answer changed, tells every [LookBuilder] to draw again:
  /// closing the switch with a page open puts the defaults back at once.
  static void refreshGate() {
    final now = isOpen();
    if (_lastGate == now) return;
    final first = _lastGate == null;
    _lastGate = now;
    if (!first) _gateTick.value++;
  }

  /// What redraws a page: a new choice, or a gate that opened or closed.
  static Listenable get changes => Listenable.merge(<Listenable>[_chosen, _gateTick]);

  /// Replaces the whole choice. The same choice again does nothing (no redraw).
  static void apply(Map<String, String> looks) {
    if (mapEquals(_chosen.value, looks)) return;
    _chosen.value = Map<String, String>.unmodifiable(looks);
  }

  /// The id chosen for [point], or null.
  static String? idOf(String point) => isOpen() ? _chosen.value[point] : null;

  /// The value the owner registered for the look chosen at [point], or null (draw the default).
  /// Read it where the widget builds, never in an initState or a static: the choice arrives
  /// after the modules register and can change while a screen is open.
  static T? of<T extends Object>(String point) {
    final id = idOf(point);
    if (id == null) return null;
    for (final e in lookRegistry.all) {
      if (e.point == point && e.look == id && e.value is T) return e.value as T;
    }
    return null;
  }

  /// The features the registered look [look] needs (of [point] when given, else of every point that registered a look by that name), or
  /// empty for a look nobody registered or one that needs none.
  static Set<String> requiresOf(String look, {String? point}) => {
        for (final e in lookRegistry.all)
          if (e.look == look && (point == null || e.point == point)) ...e.requiresFeatures,
      };

  @visibleForTesting
  static void reset() {
    _chosen.value = const <String, String>{};
    isOpen = _always;
    _lastGate = null;
  }
}

/// Draws [point] with the chosen look: [builder] gets the registered value, or null for the
/// owner's default. Draws again when the active theme changes.
class LookBuilder<T extends Object> extends StatelessWidget {
  const LookBuilder({super.key, required this.point, required this.builder});

  final String point;
  final Widget Function(BuildContext context, T? look) builder;

  @override
  Widget build(BuildContext context) => ListenableBuilder(
        listenable: Look.changes,
        builder: (context, _) => builder(context, Look.of<T>(point)),
      );
}
