import 'package:general/src/core/index.dart';
import 'package:general/src/core/model/user_model.dart';

class GetFollowerOrFollowingState extends Equatable {
  final List<UserModel> getFriends;
  final RequestState getFriendsRequest;
  final String getFriendsMessage;

  final List<UserModel> getFollowers;
  final RequestState getFollowersRequest;
  final String getFollowersMessage;


  final List<UserModel> getFollowing;
  final RequestState getFollowingRequest;
  final String getFollowingMessage;

  final List<UserModel> getVisitors;
  final RequestState getVisitorsRequest;
  final String getVisitorsMessage;

  final bool isPaginatingFollowing,
      isPaginatingFollowers,
      isPaginatingFriends,
      isPaginatingVisitors;

  final int currentPageVisitor,
      lastPageVisitor,currentPageFollowing,
      lastPageFollowing,currentPageFollowers,
            lastPageFollowers,currentPageFriends,
      lastPageFriends;
  final ScrollController scrollControllerVisitor,scrollControllerFollowing,scrollControllerFollowers,scrollControllerFriends;
  final String appBarTitle;
  final List<UserModel> localSearch;
final TextEditingController controller;
  const GetFollowerOrFollowingState({
    this.getFriends = const [],
    this.getFriendsRequest = RequestState.loading,
    this.getFriendsMessage = "",
    this.getFollowers = const [],
    this.getFollowersRequest = RequestState.loading,
    this.getFollowersMessage = "",
    this.getFollowing = const [],
    this.getFollowingRequest = RequestState.loading,
    this.getFollowingMessage = "",
    this.getVisitors = const [],
    this.getVisitorsRequest = RequestState.loading,
    this.getVisitorsMessage = "",
    this.appBarTitle = "",
    this.lastPageVisitor = -1,
    this.lastPageFollowing = -1,
    this.lastPageFollowers = -1,
    this.lastPageFriends = -1,
    this.currentPageVisitor = 1,
    this.currentPageFollowing = 1,
    this.currentPageFollowers = 1,
    this.currentPageFriends = 1,
    this.localSearch = const [],
    required this.scrollControllerVisitor,
    required this.scrollControllerFriends,
    required this.scrollControllerFollowers,
    required this.scrollControllerFollowing,
   required this.controller  ,
    this.isPaginatingFollowing = false,
    this.isPaginatingFollowers = false,
    this.isPaginatingFriends = false,
    this.isPaginatingVisitors = false,
  });

  GetFollowerOrFollowingState copyWith({
    List<UserModel>? getFriends,
    RequestState? getFriendsRequest,
    String? getFriendsMessage,
    List<UserModel>? getFollowers,
    RequestState? getFollowersRequest,
    String? getFollowersMessage,
    List<UserModel>? getFollowing,
    RequestState? getFollowingRequest,
    String? getFollowingMessage,
    List<UserModel>? getVisitors,
    RequestState? getVisitorsRequest,
    String? getVisitorsMessage,
    String? appBarTitle,
    List<UserModel>? localSearch,
    String? controller,
    int? currentPageVisitor,
    int? currentPageFollowing,
    int? currentPageFollowers,
    int? currentPageFriends,
    int? lastPageVisitor,
    int? lastPageFollowing,
    int? lastPageFollowers,
    int? lastPageFriends,
    ScrollController? scrollControllerVisitor,
    ScrollController? scrollControllerFollowing,
    ScrollController? scrollControllerFollowers,
    ScrollController? scrollControllerFriends,
    bool? isPaginatingFollowing,
    bool? isPaginatingFollowers,
    bool? isPaginatingFriends,
    bool? isPaginatingVisitors,
  }) {
    return GetFollowerOrFollowingState(
      getFriends: getFriends ?? this.getFriends,
      getFriendsRequest: getFriendsRequest ?? this.getFriendsRequest,
      getFriendsMessage: getFriendsMessage ?? this.getFriendsMessage,
      getFollowers: getFollowers ?? this.getFollowers,
      getFollowersRequest: getFollowersRequest ?? this.getFollowersRequest,
      getFollowersMessage: getFollowersMessage ?? this.getFollowersMessage,
      getFollowing: getFollowing ?? this.getFollowing,
      getFollowingRequest: getFollowingRequest ?? this.getFollowingRequest,
      getFollowingMessage: getFollowingMessage ?? this.getFollowingMessage,
      getVisitors: getVisitors ?? this.getVisitors,
      getVisitorsRequest: getVisitorsRequest ?? this.getVisitorsRequest,
      getVisitorsMessage: getVisitorsMessage ?? this.getVisitorsMessage,
      appBarTitle: appBarTitle ?? this.appBarTitle,
      localSearch: localSearch ?? this.localSearch,
      lastPageVisitor: lastPageVisitor ?? this.lastPageVisitor,
      lastPageFriends: lastPageFriends ?? this.lastPageFriends,
      lastPageFollowers: lastPageFollowers ?? this.lastPageFollowers,
      lastPageFollowing: lastPageFollowing ?? this.lastPageFollowing,
      currentPageVisitor: currentPageVisitor ?? this.currentPageVisitor,
      currentPageFollowing: currentPageFollowing ?? this.currentPageFollowing,
      currentPageFriends: currentPageFriends ?? this.currentPageFriends,
      currentPageFollowers: currentPageFollowers ?? this.currentPageFollowers,
      scrollControllerVisitor: scrollControllerVisitor ?? this.scrollControllerVisitor,
      scrollControllerFriends: scrollControllerFriends ?? this.scrollControllerFriends,
      scrollControllerFollowers: scrollControllerFollowers ?? this.scrollControllerFollowers,
      scrollControllerFollowing: scrollControllerFollowing ?? this.scrollControllerFollowing,
      isPaginatingFollowing: isPaginatingFollowing ?? this.isPaginatingFollowing,
      isPaginatingFollowers: isPaginatingFollowers ?? this.isPaginatingFollowers,
      isPaginatingFriends: isPaginatingFriends ?? this.isPaginatingFriends,
      isPaginatingVisitors: isPaginatingVisitors ?? this.isPaginatingVisitors,

      controller: this.controller.copyWith(
        text: controller
      ),

    );
  }

  @override
  List<Object?> get props => [
    getFriends,
    getFriendsMessage,
    getFriendsRequest,
        getFollowersMessage,
        getFollowersRequest,
        getFollowers,
        getFollowing,
        getFollowingRequest,
        getFollowingMessage,
        getVisitors,
        getVisitorsRequest,
        getVisitorsMessage,
        appBarTitle,
        localSearch,
    controller,
    currentPageFriends,
    lastPageFriends,
    scrollControllerFriends,
    currentPageFollowers,
    lastPageFollowers,
    scrollControllerFollowers,
    currentPageFollowing,
    lastPageFollowing,
    scrollControllerFollowing,
    currentPageVisitor,
    lastPageVisitor,
    scrollControllerVisitor,
    isPaginatingFollowing,
    isPaginatingFollowers,
    isPaginatingFriends,
    isPaginatingVisitors,
      ];
}
