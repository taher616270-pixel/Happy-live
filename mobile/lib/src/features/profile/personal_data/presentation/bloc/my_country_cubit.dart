import 'package:general/src/features/profile/personal_data/country_strings.dart';
import 'package:general/src/features/profile/personal_data/domain/use_cases/fetch_countries_uc.dart';
import 'package:general/src/features/profile/personal_data/domain/country_entity.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/profile/personal_data/domain/use_cases/fetch_my_country_uc.dart';
import 'package:general/src/features/profile/personal_data/domain/use_cases/set_my_country_uc.dart';

/// The one country screen's state: the catalog, which country is picked, and
/// the save. A user with no country yet starts on the server's suggestion
/// (account phone code, then the device region), so confirming is one tap.
class MyCountryState extends Equatable {
  const MyCountryState({
    this.loadState = RequestState.idle,
    this.saveState = RequestState.idle,
    this.countries = const [],
    this.selectedId,
    this.savedId,
    this.editable = true,
    this.mineLoaded = false,
    this.mineFailed = false,
    this.mineError = '',
    this.message = '',
  });

  final RequestState loadState;
  final RequestState saveState;
  final List<CountryEntity> countries;
  final int? selectedId;

  /// The country the account already has; null until the first one is chosen.
  final int? savedId;

  /// False when the server set the country itself: the screen shows it and lets nothing change.
  final bool editable;

  /// False until the answer about the person's own country is here: whether it can change is not known before, so nothing is pickable.
  final bool mineLoaded;

  /// What the server (or the line) said when the answer about the person's own country failed: the rows stay locked and the screen offers a retry.
  final bool mineFailed;
  final String mineError;
  final String message;

  MyCountryState copyWith({
    RequestState? loadState,
    RequestState? saveState,
    List<CountryEntity>? countries,
    int? selectedId,
    int? savedId,
    bool? editable,
    bool? mineLoaded,
    bool? mineFailed,
    String? mineError,
    String? message,
  }) =>
      MyCountryState(
        loadState: loadState ?? this.loadState,
        saveState: saveState ?? this.saveState,
        countries: countries ?? this.countries,
        selectedId: selectedId ?? this.selectedId,
        savedId: savedId ?? this.savedId,
        editable: editable ?? this.editable,
        mineLoaded: mineLoaded ?? this.mineLoaded,
        mineFailed: mineFailed ?? this.mineFailed,
        mineError: mineError ?? this.mineError,
        message: message ?? this.message,
      );

  @override
  List<Object?> get props =>
      [loadState, saveState, countries, selectedId, savedId, editable, mineLoaded, mineFailed, mineError, message];
}

class MyCountryCubit extends Cubit<MyCountryState> {
  MyCountryCubit(this._catalog, this._mine, this._set)
      : super(const MyCountryState());

  final FetchCountriesUc _catalog;
  final FetchMyCountryUc _mine;
  final SetMyCountryUc _set;

  /// [region] is the device's region (ISO-2); it only feeds the suggestion. The catalog and the person's own country are asked at the
  /// same time, and the list is drawn the moment the catalog is here: the own country (what to pre-select, whether it can change)
  /// follows when it arrives, without taking the place of a country the person already picked.
  ///
  /// When the own-country answer fails the rows stay locked with [MyCountryState.mineError] (a retry loads again), because whether the
  /// country may change is not known; [lockOnFailure] false (sign-up, nothing to protect yet) opens them as before.
  Future<void> load({String? region, bool lockOnFailure = true}) async {
    emit(state.copyWith(loadState: RequestState.loading, mineLoaded: false, mineFailed: false, mineError: ''));
    final minePending = _mine(region);
    final catalog = await _catalog();
    if (isClosed) return;
    List<CountryEntity>? countries;
    catalog.fold((_) {}, (r) => countries = r.data);
    if (countries == null || countries!.isEmpty) {
      emit(state.copyWith(loadState: RequestState.error));
      return;
    }
    // A row without a real id cannot be picked: the form would send country_id=0 and the server refuses it.
    final sorted = [...countries!.where((c) => (c.id ?? 0) > 0)]
      ..sort((a, b) => (a.name ?? '').compareTo(b.name ?? ''));
    emit(state.copyWith(loadState: RequestState.loaded, countries: sorted));
    final mine = await minePending;
    if (isClosed) return;
    int? savedId;
    int? suggestedId;
    var editable = true;
    String? failure;
    mine.fold((l) => failure = NetworkExceptions.getErrorMessage(l), (r) {
      savedId = r.data?.country?.id;
      suggestedId = r.data?.suggested?.id;
      editable = r.data?.editable ?? true;
    });
    if (failure != null && lockOnFailure) {
      emit(state.copyWith(mineFailed: true, mineError: failure));
      return;
    }
    // A country the server set cannot change: the choice is that country, whatever was tapped before the answer came.
    emit(state.copyWith(
      savedId: savedId,
      editable: editable,
      mineLoaded: true,
      selectedId: editable ? state.selectedId ?? savedId ?? suggestedId : savedId ?? state.selectedId,
    ));
  }

  void select(int id) => emit(state.copyWith(selectedId: id));

  /// True when the server stored the choice.
  Future<bool> save() async {
    final id = state.selectedId;
    if (!state.editable) {
      emit(state.copyWith(saveState: RequestState.error, message: UserCountryStrings.notEditable.tr()));
      return false;
    }
    if (id == null || state.saveState == RequestState.loading) return false;
    emit(state.copyWith(saveState: RequestState.loading));
    final result = await _set(id);
    if (isClosed) return false;
    return result.fold((left) {
      emit(state.copyWith(
        saveState: RequestState.error,
        message: NetworkExceptions.getErrorMessage(left),
      ));
      return false;
    }, (right) {
      emit(state.copyWith(
        saveState: RequestState.loaded,
        savedId: id,
        message: right.message,
      ));
      return true;
    });
  }
}
