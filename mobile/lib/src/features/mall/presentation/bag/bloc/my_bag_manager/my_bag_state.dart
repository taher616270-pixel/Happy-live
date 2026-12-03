part of'my_bag_bloc.dart';

class MyBagState extends Equatable {
  final List<MyBagEntity> carsBag;
  final RequestState carBagRequest;
  final String carBagMessage;
  final MyBagEntity? selectedItemBubble;
  final MyBagEntity? selectedItemFrame;
  final MyBagEntity? selectedItemIntro;
  final MyBagEntity? selectedItem;
  final MyBagEntity? selectedItemProfileFrame;


  final List<MyBagEntity> framesBag;
  final RequestState frameBagRequest;
  final String frameBagMessage;

  final List<MyBagEntity> bubblesBag;
  final RequestState bubbleBagRequest;
  final String bubbleBagMessage;


  final RequestState profileFrameRequest;
  final String profileFrameMessage;
  final List<MyBagEntity> profileFrames;

  final int tabBarIndex;
  final bool? isFrameNull;
  final bool? isBubbleNull;
  final bool? isIntroNull;
  final bool? isProfileFrameNull;


  final List<MyBagEntity> wabbleBag;
  final RequestState wabbleRequest;
  final String wabbleMessage;
  final MyBagEntity? selectedItemWabble;
  final bool? isWabbleNull;
  const MyBagState({
    this.wabbleBag = const [],
    this.wabbleRequest = RequestState.loading,
    this.wabbleMessage = "",
    this.selectedItemWabble,
    this.isWabbleNull,
    this.selectedItemBubble,
    this.selectedItemFrame,
    this.selectedItemIntro,
    this.selectedItemProfileFrame,
    this.selectedItem,
    this.isFrameNull,
    this.isBubbleNull,
    this.isIntroNull,
    this.isProfileFrameNull,
    this.carsBag = const [],
    this.carBagRequest = RequestState.loading,
    this.carBagMessage = "",
    this.framesBag = const [],
    this.frameBagRequest = RequestState.loading,
    this.frameBagMessage = "",
    this.bubblesBag = const [],
    this.bubbleBagRequest = RequestState.loading,
    this.bubbleBagMessage = "",
    this.profileFrameRequest = RequestState.loading,
    this.profileFrameMessage = '',
    this.profileFrames = const [],
    this.tabBarIndex = 0,

  });

  MyBagState copyWith({
    List<MyBagEntity>? carsBag,
    RequestState? carBagRequest,
    String? carBagMessage,
    List<MyBagEntity>? framesBag,
    RequestState? frameBagRequest,
    String? frameBagMessage,
    List<MyBagEntity>? bubblesBag,
    RequestState? bubbleBagRequest,
    String? bubbleBagMessage,
    RequestState? profileFrameRequest,
    String? profileFrameMessage,
    List<MyBagEntity>? profileFrames,
    int? tabBarIndex,
    MyBagEntity? selectedItemBubble,
    MyBagEntity? selectedItemFrame,
    MyBagEntity? selectedItemIntro,
    MyBagEntity? selectedItem,
    MyBagEntity? selectedItemProfileFrame,
    bool ? isFrameNull,
    bool ? isBubbleNull,
    bool ? isIntroNull,
    bool ? isProfileFrameNull,
    List<MyBagEntity>? wabbleBag,
    RequestState? wabbleRequest,
    String? wabbleMessage,
    MyBagEntity? selectedItemWabble,
    bool? isWabbleNull,
  }) {
    return MyBagState(
      wabbleBag: wabbleBag ?? this.wabbleBag,
      wabbleRequest: wabbleRequest ?? this.wabbleRequest,
      wabbleMessage: wabbleMessage ?? this.wabbleMessage,
      selectedItemWabble: selectedItemWabble ?? this.selectedItemWabble,
      isWabbleNull: isWabbleNull ?? this.isWabbleNull,
      selectedItemBubble: selectedItemBubble ?? this.selectedItemBubble,
      selectedItemProfileFrame: selectedItemProfileFrame ?? this.selectedItemProfileFrame,
      selectedItemFrame: selectedItemFrame ?? this.selectedItemFrame,
      selectedItemIntro: selectedItemIntro ?? this.selectedItemIntro,
      selectedItem: selectedItem ?? this.selectedItem,
      isFrameNull: isFrameNull ?? this.isFrameNull,
      isBubbleNull: isBubbleNull ?? this.isBubbleNull,
      isIntroNull: isIntroNull ?? this.isIntroNull,
      isProfileFrameNull: isProfileFrameNull ?? this.isProfileFrameNull,
      carsBag: carsBag ?? this.carsBag,
      carBagRequest: carBagRequest ?? this.carBagRequest,
      carBagMessage: carBagMessage ?? this.carBagMessage,
      framesBag: framesBag ?? this.framesBag,
      frameBagRequest: frameBagRequest ?? this.frameBagRequest,
      frameBagMessage: frameBagMessage ?? this.frameBagMessage,
      bubblesBag: bubblesBag ?? this.bubblesBag,
      bubbleBagRequest: bubbleBagRequest ?? this.bubbleBagRequest,
      bubbleBagMessage: bubbleBagMessage ?? this.bubbleBagMessage,
      profileFrameRequest: profileFrameRequest ?? this.profileFrameRequest,
      profileFrameMessage: profileFrameMessage ?? this.profileFrameMessage,
      profileFrames: profileFrames ?? this.profileFrames,
      tabBarIndex: tabBarIndex ?? this.tabBarIndex,

    );
  }

  @override
  List<Object?> get props => [
    carsBag,
    carBagMessage,
    carBagRequest,
    frameBagMessage,
    frameBagRequest,
    framesBag,
    bubblesBag,
    bubbleBagRequest,
    bubbleBagMessage,
    tabBarIndex,
    selectedItemBubble,
    selectedItemFrame,
    selectedItemIntro,
    selectedItemProfileFrame,
    profileFrameRequest,
    profileFrameMessage,
    profileFrames,
    selectedItem,
    isFrameNull,
    isBubbleNull,
    isIntroNull,
    isProfileFrameNull,
    wabbleBag,
    wabbleRequest,
    wabbleMessage,
    selectedItemWabble,
    isWabbleNull,
  ];
}

/// The per-tab slice of [MyBagState], by [StoreTab]: the bag page, the tab
/// view and the product card read their tab through these instead of each
/// keeping its own chain of ternaries. Adding a tab to [StoreTab] without
/// answering here is a compile error.
extension MyBagStateTabs on MyBagState {
  List<MyBagEntity> bagFor(StoreTab tab) => switch (tab) {
        StoreTab.bubble => bubblesBag,
        StoreTab.frame => framesBag,
        StoreTab.intro => carsBag,
        StoreTab.profileFrame => profileFrames,
        StoreTab.wabble => wabbleBag,
      };

  RequestState requestFor(StoreTab tab) => switch (tab) {
        StoreTab.bubble => bubbleBagRequest,
        StoreTab.frame => frameBagRequest,
        StoreTab.intro => carBagRequest,
        StoreTab.profileFrame => profileFrameRequest,
        StoreTab.wabble => wabbleRequest,
      };

  MyBagEntity? selectedFor(StoreTab tab) => switch (tab) {
        StoreTab.bubble => selectedItemBubble,
        StoreTab.frame => selectedItemFrame,
        StoreTab.intro => selectedItemIntro,
        StoreTab.profileFrame => selectedItemProfileFrame,
        StoreTab.wabble => selectedItemWabble,
      };

  bool isClearedFor(StoreTab tab) => switch (tab) {
        StoreTab.bubble => isBubbleNull == true,
        StoreTab.frame => isFrameNull == true,
        StoreTab.intro => isIntroNull == true,
        StoreTab.profileFrame => isProfileFrameNull == true,
        StoreTab.wabble => isWabbleNull == true,
      };
}
