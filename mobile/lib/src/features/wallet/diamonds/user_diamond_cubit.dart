import 'package:flutter/foundation.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:general/src/features/wallet/diamonds/user_diamond_api.dart';
import 'package:general/src/features/wallet/diamonds/user_diamond_models.dart';

enum UserDiamondStatus { loading, error, ready }

@immutable
class UserDiamondState {
  const UserDiamondState({
    this.status = UserDiamondStatus.loading,
    this.summary,
    this.lines = const [],
    this.hasMore = false,
    this.loadingMore = false,
    this.converting = false,
    this.highlightId,
  });

  final UserDiamondStatus status;
  final UserDiamondSummary? summary;
  final List<UserDiamondLine> lines;
  final bool hasMore;
  final bool loadingMore;

  /// A conversion is in flight: the field is read-only and the button loading, a second press does nothing.
  final bool converting;

  /// The line a finished conversion just added (the list tints it for a moment).
  final int? highlightId;

  UserDiamondState copyWith({
    UserDiamondStatus? status,
    UserDiamondSummary? summary,
    List<UserDiamondLine>? lines,
    bool? hasMore,
    bool? loadingMore,
    bool? converting,
    int? highlightId,
    bool clearHighlight = false,
  }) =>
      UserDiamondState(
        status: status ?? this.status,
        summary: summary ?? this.summary,
        lines: lines ?? this.lines,
        hasMore: hasMore ?? this.hasMore,
        loadingMore: loadingMore ?? this.loadingMore,
        converting: converting ?? this.converting,
        highlightId: clearHighlight ? null : (highlightId ?? this.highlightId),
      );
}

/// What a conversion attempt came to, for the screen to say (a toast) and for the coin balance to follow.
@immutable
class UserDiamondOutcome {
  const UserDiamondOutcome.done(UserDiamondConversion this.conversion)
      : refusal = null;
  const UserDiamondOutcome.refused(UserDiamondRefusal this.refusal)
      : conversion = null;

  final UserDiamondConversion? conversion;
  final UserDiamondRefusal? refusal;
}

/// The diamond tab's state: the balance and price, the ledger by pages, and the conversion with one idempotency key per attempt.
class UserDiamondCubit extends Cubit<UserDiamondState> {
  UserDiamondCubit(this._api, {this.onConverted, String Function()? newKey})
      : _newKey = newKey ?? _defaultKey,
        super(const UserDiamondState());

  final UserDiamondApi _api;

  /// Called after a conversion succeeded (the wallet refreshes the coin balance it shows).
  final void Function(UserDiamondConversion conversion)? onConverted;
  final String Function() _newKey;
  int _page = 1;
  int _serial = 0;
  ({int amount, int coins, String key})? _attempt;

  static String _defaultKey() => 'ud-${DateTime.now().microsecondsSinceEpoch}-${Object().hashCode.toRadixString(36)}';

  Future<void> load() async {
    final serial = ++_serial;
    emit(state.copyWith(status: UserDiamondStatus.loading));
    try {
      final summary = await _api.summary();
      final page = await _api.log(1);
      if (serial != _serial) return;
      _page = 1;
      emit(UserDiamondState(status: UserDiamondStatus.ready, summary: summary, lines: page.lines, hasMore: page.hasMore));
    } catch (_) {
      if (serial != _serial) return;
      emit(state.copyWith(status: UserDiamondStatus.error));
    }
  }

  /// A pull to refresh: the screen stays as it is while the new numbers come.
  Future<void> refresh() async {
    final serial = ++_serial;
    try {
      final summary = await _api.summary();
      final page = await _api.log(1);
      if (serial != _serial) return;
      _page = 1;
      emit(state.copyWith(status: UserDiamondStatus.ready, summary: summary, lines: page.lines, hasMore: page.hasMore));
    } catch (_) {
      // the numbers on screen stay: a failed refresh is not a reason to blank them
    }
  }

  Future<void> loadMore() async {
    if (!state.hasMore || state.loadingMore || state.status != UserDiamondStatus.ready) return;
    emit(state.copyWith(loadingMore: true));
    try {
      final next = await _api.log(_page + 1);
      _page += 1;
      final known = state.lines.map((l) => l.id).toSet();
      emit(state.copyWith(loadingMore: false, hasMore: next.hasMore, lines: [...state.lines, ...next.lines.where((l) => !known.contains(l.id))]));
    } catch (_) {
      emit(state.copyWith(loadingMore: false));
    }
  }

  /// One attempt: one key for the same (amount, coins), kept until the server answers (done or an explicit refusal), so a press repeated after a
  /// timeout reaches the same conversion and moves nothing twice; a refusal changes nothing on screen but a moved price.
  Future<UserDiamondOutcome?> convert({required int amount, required int expectedCoins, String? key}) async {
    if (state.converting || state.summary == null) return null;
    emit(state.copyWith(converting: true));
    final held = _attempt;
    final sameAttempt = held != null && held.amount == amount && held.coins == expectedCoins;
    final sent = key ?? (sameAttempt ? held.key : _newKey());
    _attempt = (amount: amount, coins: expectedCoins, key: sent);
    try {
      final result = await _api.convert(amount: amount, expectedCoins: expectedCoins, key: sent);
      _attempt = null;
      final fresh = await _api.log(1).then<({List<UserDiamondLine> lines, bool hasMore})?>((v) => v).catchError((_) => null);
      _page = 1;
      emit(state.copyWith(
        converting: false,
        summary: state.summary!.withBalance(result.diamondBalance),
        lines: fresh?.lines ?? state.lines,
        hasMore: fresh?.hasMore ?? state.hasMore,
        highlightId: (fresh?.lines.isNotEmpty ?? false) ? fresh!.lines.first.id : null,
        clearHighlight: !(fresh?.lines.isNotEmpty ?? false),
      ));
      onConverted?.call(result);
      return UserDiamondOutcome.done(result);
    } on UserDiamondRefusal catch (refusal) {
      _attempt = null;
      emit(state.copyWith(
        converting: false,
        summary: refusal.newRate == null ? null : UserDiamondSummary(balance: state.summary!.balance, rate: refusal.newRate),
      ));
      return UserDiamondOutcome.refused(refusal);
    } catch (_) {
      emit(state.copyWith(converting: false));
      return const UserDiamondOutcome.refused(UserDiamondRefusal(''));
    }
  }
}
