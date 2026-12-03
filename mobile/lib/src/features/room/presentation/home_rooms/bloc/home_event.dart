part of 'home_bloc.dart';

sealed class HomeEvent extends Equatable {
  final bool isLastCreateLoading,
      isPopularLoading,
      isGlobalLoading,
      isFollowLoading,
      isFriendsLoading;

  final int currentIndex, myRoomTabControllerIndex;
  final int popularIndex;
  final int globalIndex;
  final int followIndex;
  final int friendsIndex;

  const HomeEvent({
    this.isPopularLoading = true,
    this.isGlobalLoading = true,
    this.isFollowLoading = true,
    this.isFriendsLoading = true,
    this.isLastCreateLoading = true,
    this.currentIndex = 1,
    this.popularIndex = 0,
    this.globalIndex = 0,
    this.followIndex = 0,
    this.friendsIndex = 0,
    this.myRoomTabControllerIndex = 0,
  });
  @override
  List<Object?> get props => [
        isPopularLoading,
        isGlobalLoading,
        isFollowLoading,
        currentIndex,
      ];
}

final class FetchPopularRoomsEvent extends HomeEvent {
  final bool? isFirstPage;
  final int? countryId;
  const FetchPopularRoomsEvent({
    super.isPopularLoading,
    this.countryId,
    this.isFirstPage,
  });
}

final class FilterPopularRoomsEvent extends HomeEvent {
  final int? countryId;
  final bool? isLoading;
  final bool isFirstPage;

  const FilterPopularRoomsEvent({
    this.countryId,
    this.isLoading,
    this.isFirstPage = false,
  });
}

final class FetchGlobalRoomsEvent extends HomeEvent {
  final int? globalCountryId;
  final bool? isFirstPage;
  const FetchGlobalRoomsEvent({
    super.isGlobalLoading,
    this.globalCountryId,
    this.isFirstPage,
  });
}

final class FetchFollowRoomsEvent extends HomeEvent {
  final bool isFirstPage;
  const FetchFollowRoomsEvent({
    super.isFollowLoading,
    this.isFirstPage = false,
  });
}

final class FetchLastCreateRoomsEvent extends HomeEvent {
  final bool isFirstPage;
  const FetchLastCreateRoomsEvent({super.isLastCreateLoading, this.isFirstPage = false});
}

final class FetchFriendsRoomsEvent extends HomeEvent {
  final bool isFirstPage;
  const FetchFriendsRoomsEvent({
    super.isFriendsLoading,
    this.isFirstPage = false,
  });
}

final class PopularAddListenerEvent extends HomeEvent {
  const PopularAddListenerEvent();
}

final class GlobalAddListenerEvent extends HomeEvent {
  const GlobalAddListenerEvent();
}

final class FollowAddListenerEvent extends HomeEvent {
  const FollowAddListenerEvent();
}

final class LastCreateLAddListenerEvent extends HomeEvent {
  const LastCreateLAddListenerEvent();
}

final class FriendsAddListenerEvent extends HomeEvent {
  const FriendsAddListenerEvent();
}

final class FilterAddListenerEvent extends HomeEvent {
  const FilterAddListenerEvent();
}

final class PopularRemoveListenerEvent extends HomeEvent {
  const PopularRemoveListenerEvent();
}

final class GlobalRemoveListenerEvent extends HomeEvent {
  const GlobalRemoveListenerEvent();
}

final class FollowRemoveListenerEvent extends HomeEvent {
  const FollowRemoveListenerEvent();
}

final class LastCreateRemoveListenerEvent extends HomeEvent {
  const LastCreateRemoveListenerEvent();
}

final class FriendsRemoveListenerEvent extends HomeEvent {
  const FriendsRemoveListenerEvent();
}

final class FilterRemoveListenerEvent extends HomeEvent {
  const FilterRemoveListenerEvent();
}

final class ChangeCurrentIndexEvent extends HomeEvent {
  const ChangeCurrentIndexEvent({super.currentIndex});
}

