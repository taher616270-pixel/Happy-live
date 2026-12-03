part of 'mall_bloc.dart';

/// One mall tab's list, its request state and its error message.
class MallTabData extends Equatable {
  final List<MallEntity> items;
  final RequestState request;
  final String message;

  const MallTabData({
    this.items = const [],
    this.request = RequestState.loading,
    this.message = "",
  });

  MallTabData copyWith({
    List<MallEntity>? items,
    RequestState? request,
    String? message,
  }) {
    return MallTabData(
      items: items ?? this.items,
      request: request ?? this.request,
      message: message ?? this.message,
    );
  }

  @override
  List<Object?> get props => [items, request, message];
}

class GetDataMallStates extends Equatable {
  /// Per ware type (see [StoreTab]); a tab nobody asked for yet is the default
  /// [MallTabData] (loading, empty).
  final Map<int, MallTabData> tabs;
  final MallEntity? selectedItem;
  final int tabBarIndex;

  /// What a kind's add-on loaded with its list and what the user picked in it, per ware type (its categories and the
  /// category picked, null = the first). Plain kinds have none.
  final Map<int, Object?> extras;
  final Map<int, int?> picks;

  const GetDataMallStates({
    this.selectedItem,
    this.tabs = const {},
    this.tabBarIndex = 0,
    this.extras = const {},
    this.picks = const {},
  });

  /// What the tab of [wareType] lists: its items, narrowed by its kind's add-on to what the user picked (its category).
  List<MallEntity> visible(int wareType) {
    final kind = StoreKinds.of(wareType);
    final items = tab(wareType).items;

    return kind == null ? items : kind.visibleItems(items, extras[wareType], picks[wareType]);
  }

  MallTabData tab(int wareType) => tabs[wareType] ?? const MallTabData();

  List<MallEntity> get bubblesMall => tab(5).items;
  RequestState get bubbleMallRequest => tab(5).request;
  String get bubbleMallMessage => tab(5).message;
  List<MallEntity> get framesMall => tab(4).items;
  RequestState get frameMallRequest => tab(4).request;
  String get frameMallMessage => tab(4).message;
  List<MallEntity> get carsMall => tab(6).items;
  RequestState get carMallRequest => tab(6).request;
  String get carMallMessage => tab(6).message;
  List<MallEntity> get emojisMall => tab(25).items;
  RequestState get emojisMallRequest => tab(25).request;
  String get emojisMallMessage => tab(25).message;
  List<MallEntity> get profileFramesMall => tab(28).items;
  RequestState get profileFramesMallRequest => tab(28).request;
  String get profileFramesMallMessage => tab(28).message;

  GetDataMallStates copyWith({
    MallEntity? selectedItem,
    int? wareType,
    MallTabData? tabData,
    int? tabBarIndex,
    (int, Object?)? extraOf,
    (int, int?)? pickOf,
  }) {
    return GetDataMallStates(
      extras: extraOf == null ? extras : {...extras, extraOf.$1: extraOf.$2},
      picks: pickOf == null ? picks : {...picks, pickOf.$1: pickOf.$2},
      selectedItem: selectedItem ?? this.selectedItem,
      tabs: wareType == null || tabData == null
          ? tabs
          : {...tabs, wareType: tabData},
      tabBarIndex: tabBarIndex ?? this.tabBarIndex,
    );
  }

  @override
  List<Object?> get props => [
        tabs,
        tabBarIndex,
        selectedItem,
        extras,
        picks,
      ];
}
