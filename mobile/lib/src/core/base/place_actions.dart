import 'package:flutter/foundation.dart';
import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/constants/enums.dart';
import 'package:general/src/core/entities/user_entity.dart';

/// How an action a feature offers in a place ended. [unavailable] is the answer
/// when no feature fills the place (nothing was sent).
class ActionOutcome {
  const ActionOutcome._(this.ok, this.error, this.unavailable);

  const ActionOutcome.done() : this._(true, null, false);

  const ActionOutcome.failed(String error) : this._(false, error, false);

  const ActionOutcome.unavailable() : this._(false, null, true);

  /// What a place answers: `{'ok': bool, 'error': String?}`; null = nobody home.
  factory ActionOutcome.fromAnswer(Map<String, Object?>? answer) {
    if (answer == null) return const ActionOutcome.unavailable();
    if (answer['ok'] == true) return const ActionOutcome.done();
    return ActionOutcome.failed('${answer['error'] ?? ''}');
  }

  Map<String, Object?> toAnswer() =>
      <String, Object?>{'ok': ok, if (error != null) 'error': error};

  final bool ok;
  final String? error;
  final bool unavailable;
}

/// Asking a place to do something, by its text key. Nobody fills the place:
/// nothing happens and the answer is "unavailable".
abstract final class PlaceActions {
  const PlaceActions._();

  /// Whether some feature fills [place] right now (the server's switch applied).
  static bool available(String place) => Places.entries(place).isNotEmpty;

  /// Whether the feature that fills [place] says it is on right now: its entry
  /// carries `on`, a function it answers with (a switch from the
  /// server, say). Nobody in the place = off.
  static bool isOn(String place) {
    final all = Places.entries(place);
    if (all.isEmpty) return false;
    return all.first.get<bool Function()>('on')?.call() ?? true;
  }

  static final Map<String, Object> _constants = {};

  /// A value the feature that fills [place] keeps and changes over time (its
  /// entry's `listenable`); [fallback] when nobody fills the place.
  static ValueListenable<T> watch<T>(String place, T fallback) {
    final current = Places.read<ValueListenable<T>>(place, 'listenable');
    if (current != null) return current;
    return _constants.putIfAbsent(place, () => ValueNotifier<T>(fallback))
        as ValueListenable<T>;
  }

  static Future<ActionOutcome> run(String place, Map<String, Object?> args) async =>
      ActionOutcome.fromAnswer(await Places.call(place, args));

  /// Same, when the caller does not wait for or read the answer.
  static void fire(String place, Map<String, Object?> args) {
    Places.call(place, args);
  }
}

/// A page of people a screen picks one from: the people, how the load went, and
/// the controller that pages the list.
class PeopleFeed {
  const PeopleFeed({
    this.people = const [],
    this.request = RequestState.loaded,
    this.message = '',
    this.scrollController,
  });

  final List<UserEntity> people;
  final RequestState request;
  final String message;
  final ScrollController? scrollController;
}

/// A list of people some feature keeps (a contact list), read by its place key. The
/// filler puts `feed` (a [PeopleFeed] listenable) and `loaded` in the entry's
/// data and answers the `op`s of `call`: `load` (`showLoading`, `keyword`),
/// `listen_scroll`, `stop_scroll`. With nobody in the place the feed is empty
/// and every op does nothing.
class PeopleSource {
  const PeopleSource(this.place);

  final String place;

  static final ValueNotifier<PeopleFeed> _empty =
      ValueNotifier<PeopleFeed>(const PeopleFeed());

  PlaceEntry? get _entry {
    final all = Places.entries(place);
    return all.isEmpty ? null : all.first;
  }

  bool get available => _entry != null;

  ValueListenable<PeopleFeed> get feed {
    final make = _entry?.get<ValueListenable<PeopleFeed> Function()>('feed');
    return make == null ? _empty : make();
  }

  bool get loaded => _entry?.get<bool Function()>('loaded')?.call() ?? true;

  void load({bool showLoading = false, String keyword = ''}) => _op(
      'load', {'showLoading': showLoading, 'keyword': keyword});

  void listenScroll() => _op('listen_scroll', const {});

  void stopScroll() => _op('stop_scroll', const {});

  void _op(String op, Map<String, Object?> args) {
    PlaceActions.fire(place, <String, Object?>{'op': op, ...args});
  }
}
