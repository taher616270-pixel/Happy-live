part of'my_bag_bloc.dart';

abstract class MyBagEvent extends Equatable {
  final int index;
  final bool? isLoading;

  final MyBagEntity? selectedItem;

  const MyBagEvent({this.index = 0, this.isLoading = false, this.selectedItem});

  @override
  List<Object?> get props => [index, selectedItem];
}

class SelectBagItemEvent extends MyBagEvent {
  final int? type;

  const SelectBagItemEvent({required super.selectedItem, this.type});
}

class GetFramesMyBagEvent extends MyBagEvent {
  const GetFramesMyBagEvent({super.isLoading});
}

class GetBubbleBackPackMyBagEvent extends MyBagEvent {
  const GetBubbleBackPackMyBagEvent({super.isLoading});
}

class GetEntrieMyBagEvent extends MyBagEvent {
  const GetEntrieMyBagEvent({super.isLoading});
}

class GetProfileFrameMyBagEvent extends MyBagEvent {
  const GetProfileFrameMyBagEvent({super.isLoading});
}

/// Re-reads every bag tab that is already loaded: what is worn changed
/// somewhere else (see WearChanged), so the cached "worn" marks are stale.
class RefreshLoadedBagTabsEvent extends MyBagEvent {
  const RefreshLoadedBagTabsEvent();
}

/// The load event of a tab; the switch is exhaustive over [StoreTab].
MyBagEvent loadBagEventFor(StoreTab tab, {bool isLoading = false}) =>
    switch (tab) {
      StoreTab.bubble => GetBubbleBackPackMyBagEvent(isLoading: isLoading),
      StoreTab.frame => GetFramesMyBagEvent(isLoading: isLoading),
      StoreTab.intro => GetEntrieMyBagEvent(isLoading: isLoading),
      StoreTab.profileFrame => GetProfileFrameMyBagEvent(isLoading: isLoading),
      StoreTab.wabble => GetWabbleMyBagEvent(isLoading: isLoading),
    };

class GetWabbleMyBagEvent extends MyBagEvent {
  const GetWabbleMyBagEvent({super.isLoading});
}

class LocalChangeDataEvent extends MyBagEvent {
  final String itemId;
  final MallOrBagType tabType;
  final bool useType;

  const LocalChangeDataEvent({required this.itemId,
    required this.tabType,
    required this.useType,
  });
}

class ChangeAppBarUIEvent extends MyBagEvent {

  const ChangeAppBarUIEvent({required super.index});
}

