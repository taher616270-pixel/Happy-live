import 'dart:async';

import 'package:general/src/core/index.dart';
import 'package:general/src/features/mall/mall.dart';
import 'package:general/src/features/mall/look_caches.dart';

part 'mall_event.dart';
part 'mall_state.dart';

class MallBloc extends Bloc<MallEvent, GetDataMallStates> {
  final GetMallDataUseCase getMallDataUseCase;

  MallBloc({
    required this.getMallDataUseCase,
  }) : super(const GetDataMallStates()) {
    on<GetMallTabEvent>(_onGetTab);
    on<SelectKindPickEvent>(_onSelectKindPick);
    on<ChangeAppBarUIMallEvent>(changeAppBarUI);
    on<SelectMallItemEvent>(_onSelectMallItem);
  }

  /// One loader for every tab: the ware type decides the request and where the
  /// result lands (see StoreTab for the list of tabs).
  Future<void> _onGetTab(
      GetMallTabEvent event, Emitter<GetDataMallStates> emit) async {
    try {
      await _loadTab(event, emit);
    } finally {
      if (event.done?.isCompleted == false) event.done!.complete();
    }
  }

  Future<void> _loadTab(
      GetMallTabEvent event, Emitter<GetDataMallStates> emit) async {
    final wareType = event.wareType;
    if (event.isLoading == true) {
      emit(state.copyWith(
        wareType: wareType,
        tabData: state.tab(wareType).copyWith(request: RequestState.loading),
      ));
    }

    // A kind whose items come from another feature loads them with its list (StoreKind.loadExtra). That failing is not "nothing": it is caught
    // here (also while the store's own list is still loading, so the error never goes unhandled) and the tab says so when it has nothing else.
    final kind = StoreKinds.of(wareType);
    final extraRequest = kind == null
        ? null
        : (() async {
            try {
              return (await kind.loadExtra(), null as Object?);
            } catch (error) {
              return (null as Object?, error as Object?);
            }
          })();
    final result = await getMallDataUseCase.call(wareType);
    final (extra, extraError) = extraRequest == null ? (null, null) : await extraRequest;
    Future<void>? stamping;
    result.fold(
      (left) => emit(
        state.copyWith(
          wareType: wareType,
          tabData: state.tab(wareType).copyWith(
                request: RequestState.error,
                message: NetworkExceptions.getErrorMessage(left),
              ),
        ),
      ),
      (right) {
        final items = right.data ?? const <MallEntity>[];
        final firstItem = kind == null
            ? (items.isEmpty ? null : items.first)
            : kind
                .visibleItems(items, extra, state.picks[wareType])
                .firstOrNull;
        // A kind that brings its items from elsewhere (loadExtra) has an empty list in the store itself: its tab is
        // empty only when the kind shows nothing either and has no category strip of its own to show.
        final shown = kind == null
            ? items
            : kind.visibleItems(items, extra, state.picks[wareType]);
        final hasShelf = kind != null &&
            kind.effectivePick(items, extra, state.picks[wareType]) != null;
        if (extraError != null && shown.isEmpty && !hasShelf) {
          emit(
            state.copyWith(
              wareType: wareType,
              tabData: state.tab(wareType).copyWith(
                    request: RequestState.error,
                    message: extraError is NetworkExceptions ? NetworkExceptions.getErrorMessage(extraError) : extraError.toString(),
                  ),
            ),
          );
          return;
        }
        emit(
          state.copyWith(
            selectedItem: firstItem,
            extraOf: kind == null ? null : (wareType, extra),
            wareType: wareType,
            tabData: state.tab(wareType).copyWith(
                  items: right.data,
                  request: items.isNotEmpty || shown.isNotEmpty || hasShelf
                      ? RequestState.loaded
                      : handleLoadedResponse<List<MallEntity>?>(right.data),
                ),
          ),
        );
        // Ware type 6 = entrance intros and 4 = mall frames: stamp the
        // client's time so the next app-check compares against it
        // (cache_update.intro / cache_update.frames).
        if (wareType == 6) {
          stamping = LookStamp.intro.save();
        } else if (wareType == 4) {
          stamping = LookStamp.mallFrame.save();
        }
      },
    );
    await stamping;
  }

  Future<void> _onSelectKindPick(
      SelectKindPickEvent event, Emitter<GetDataMallStates> emit) async {
    final kind = StoreKinds.of(event.wareType);
    if (kind == null) return;
    final pick = kind.effectivePick(state.tab(event.wareType).items, state.extras[event.wareType], event.pick);
    emit(state.copyWith(
      pickOf: (event.wareType, pick),
      selectedItem: kind
          .visibleItems(state.tab(event.wareType).items,
              state.extras[event.wareType], pick)
          .firstOrNull,
    ));
  }

  Future<void> changeAppBarUI(
      ChangeAppBarUIMallEvent event, Emitter<GetDataMallStates> emit) async {
    emit(state.copyWith(tabBarIndex: event.index));
  }

  Future<void> _onSelectMallItem(
      SelectMallItemEvent event, Emitter<GetDataMallStates> emit) async {
    emit(state.copyWith(selectedItem: event.selectedItem));
  }
}
