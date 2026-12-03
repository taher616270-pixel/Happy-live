import 'package:general/src/features/profile/social/social_user.dart';
import 'dart:async';

import 'package:collection/collection.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';
import 'package:general/src/core/model/user_model.dart';
import 'package:general/src/features/profile/social/domain/fff_parameter.dart';
import 'package:general/src/features/profile/social/presentation/f_f_f_v/bloc/bloc_get_f_f_f/get_follower_or_following_event.dart';
import 'package:general/src/features/profile/social/presentation/f_f_f_v/bloc/bloc_get_f_f_f/get_follower_or_following_state.dart';

import 'package:general/src/features/profile/social/domain/use_case/get_friends_or_followers_use_case.dart';
import 'package:general/src/features/profile/social/domain/use_case/get_visitors_usecase.dart';

class GetFollowerOrFollowingBloc
    extends Bloc<BaseGetFollowerOrFollowingEvent, GetFollowerOrFollowingState> {
  final GetFriendsOrFollowersUseCase getFriendsOrFollowersUseCase;
  final GetVisitorsUc getVisitorsUc;

  GetFollowerOrFollowingBloc({
    required this.getFriendsOrFollowersUseCase,
    required this.getVisitorsUc,
  }) : super(GetFollowerOrFollowingState(
            controller: TextEditingController(),
            scrollControllerVisitor: ScrollController(),
            scrollControllerFriends: ScrollController(),
            scrollControllerFollowers: ScrollController(),
            scrollControllerFollowing: ScrollController())) {
    on<GetFriendsEvent>(_getFriendsEvent);
    on<GetFollowersEvent>(_getFollowersEvent);
    on<GetFollowersThemEvent>(_getFollowersThemEvent);
    on<GetVisitorsEvent>(_getVisitors);

    on<AddListenerVisitorsEvent>(_addEventListenerVisitors);
    on<AddListenerFriendsEvent>(_addEventListenerFriends);
    on<AddListenerFollowersEvent>(_addEventListenerFollowers);
    on<AddListenerFollowingEvent>(_addEventListenerFollowing);

    on<RemoveListenerVisitorsEvent>(_removeEventListenerVisitors);
    on<RemoveListenerFriendsEvent>(_removeEventListenerFriends);
    on<RemoveListenerFollowersEvent>(_removeEventListenerFollowers);
    on<RemoveListenerFollowingEvent>(_removeEventListenerFollowing);

    on<MakeFollowLocallyEvent>(makeFollowLocally);
    on<MakeUnfollowLocallyEvent>(makeUnfollowLocally);
    on<MakeUnfriendLocallyEvent>(makeUnfriendLocally);

    on<ChangeAppBarTitleEvent>(changeAppBarTitle);
    on<RemoveUserEvent>(_removeUser);
    on<RestoreSocialEvent>(_restore);
    on<RefreshSocialListsEvent>(_refreshLists);
    on<ListOnScreenEvent>((event, emit) => _onScreen.add(event.list));
    on<ListOffScreenEvent>((event, emit) => _onScreen.remove(event.list));
  }

  /// The lists as a screen numbers them (the index of the follow screen, `SocialTab.index`).
  static const int _following = 0, _followers = 1, _friends = 2, _visitors = 3;

  /// The lists a screen shows a person now (one entry per screen: a list can be on two screens at once).
  final List<int> _onScreen = [];

  /// The friends are paged for a picker of another feature (`AddListenerFriendsEvent.refresh`): their pages say `refresh`.
  bool _friendsPagedByApp = false;

  FutureOr<void> changeAppBarTitle(ChangeAppBarTitleEvent event,
      Emitter<GetFollowerOrFollowingState> emit) async {
    emit(state.copyWith(appBarTitle: event.title));
  }

  FutureOr<void> _getFriendsEvent(
    GetFriendsEvent event,
    Emitter<GetFollowerOrFollowingState> emit,
  ) async {
    if (state.getFriends.isNotEmpty && state.currentPageFriends > 1) {
      emit(state.copyWith(isPaginatingFriends: true));
    }
    final result = await getFriendsOrFollowersUseCase.call(FFFParameter(
        type: '3', page: state.currentPageFriends, keyWord: event.keyWord, refresh: event.refresh));
    result.fold(
        (left) => emit(state.copyWith(
            getFriendsRequest: handleErrorResponse(left),
            isPaginatingFriends: false,
            getFriendsMessage: NetworkExceptions.getErrorMessage(left))),
        (right) {
      emit(state.copyWith(
        lastPageFriends: right.paginates?.lastPage,
        getFriendsRequest: handleLoadedResponse<List<UserModel>>(right.data),
        isPaginatingFriends: false,
        getFriends: handlePaginationResponse<UserModel>(
          result: right.data,
          currentList: state.getFriends,
          currentPage: state.currentPageFriends,
        ),
      ));
    });
  }

  FutureOr<void> _getFollowersEvent(GetFollowersEvent event,
      Emitter<GetFollowerOrFollowingState> emit) async {
    if (state.getFollowers.isNotEmpty && state.currentPageFollowers > 1) {
      emit(state.copyWith(isPaginatingFollowers: true));
    }
    final result = await getFriendsOrFollowersUseCase.call(FFFParameter(
        type: '2', page: state.currentPageFollowers, keyWord: event.keyWord, refresh: event.refresh));
    result.fold(
        (l) => emit(state.copyWith(
            getFollowersRequest: handleErrorResponse(l),
            isPaginatingFollowers: false,
            getFollowersMessage: NetworkExceptions.getErrorMessage(l))), (r) {
      emit(state.copyWith(
        lastPageFollowers: r.paginates?.lastPage,
        getFollowersRequest: handleLoadedResponse<List<UserModel>>(r.data),
        isPaginatingFollowers: false,
        getFollowers: handlePaginationResponse<UserModel>(
          result: r.data,
          currentList: state.getFollowers,
          currentPage: state.currentPageFollowers,
        ),
      ));
    });
  }

  FutureOr<void> _getFollowersThemEvent(GetFollowersThemEvent event,
      Emitter<GetFollowerOrFollowingState> emit) async {
    if (state.getFollowing.isNotEmpty && state.currentPageFollowing > 1) {
      emit(state.copyWith(isPaginatingFollowing: true));
    }
    final result = await getFriendsOrFollowersUseCase.call(FFFParameter(
        type: '1', page: state.currentPageFollowing, keyWord: event.keyWord, refresh: event.refresh));
    result.fold(
      (left) => emit(
        state.copyWith(
          getFollowingRequest: handleErrorResponse(left),
          isPaginatingFollowing: false,
          getFollowingMessage: NetworkExceptions.getErrorMessage(left),
        ),
      ),
      (right) {
        emit(
          state.copyWith(
            lastPageFollowing: right.paginates?.lastPage,
            getFollowingRequest:
                handleLoadedResponse<List<UserModel>>(right.data),
            isPaginatingFollowing: false,
            getFollowing: handlePaginationResponse<UserModel>(
              result: right.data,
              currentList: state.getFollowing,
              currentPage: state.currentPageFollowing,
            ),
          ),
        );
      },
    );
  }

  FutureOr<void> _getVisitors(
      GetVisitorsEvent event, Emitter<GetFollowerOrFollowingState> emit) async {
    if (event.loading) {
      emit(state.copyWith(getVisitorsRequest: RequestState.loading));
    } else if (state.getVisitors.isNotEmpty && state.currentPageVisitor > 1) {
      emit(state.copyWith(isPaginatingVisitors: true));
    }

    final result = await getVisitorsUc.call(FFFParameter(
        type: '1', page: state.currentPageVisitor, keyWord: event.keyWord, refresh: event.refresh));

    result.fold(
      (failure) {
        emit(state.copyWith(
          getVisitorsRequest: handleErrorResponse(failure),
          isPaginatingVisitors: false,
          getVisitorsMessage: NetworkExceptions.getErrorMessage(failure),
        ));
      },
      (visitorsResponse) {
        emit(state.copyWith(
          lastPageVisitor: visitorsResponse.paginates?.lastPage,
          getVisitorsRequest:
              handleLoadedResponse<List<UserModel>>(visitorsResponse.data),
          isPaginatingVisitors: false,
          getVisitors: handlePaginationResponse<UserModel>(
            result: visitorsResponse.data,
            currentList: state.getVisitors,
            currentPage: state.currentPageVisitor,
          ),
        ));
      },
    );
  }

  void _removeEventListenerVisitors(
    RemoveListenerVisitorsEvent event,
    Emitter<GetFollowerOrFollowingState> emit,
  ) {
    final visitorsScroll = state.scrollControllerVisitor
      ..removeListener(_listenerVisitorScroll);
    emit(state.copyWith(scrollControllerVisitor: visitorsScroll));
  }

  void _removeEventListenerFriends(
    RemoveListenerFriendsEvent event,
    Emitter<GetFollowerOrFollowingState> emit,
  ) {
    final friendsScroll = state.scrollControllerFriends
      ..removeListener(_listenerFriendsScroll);
    emit(state.copyWith(scrollControllerFriends: friendsScroll));
  }

  void _removeEventListenerFollowers(
    RemoveListenerFollowersEvent event,
    Emitter<GetFollowerOrFollowingState> emit,
  ) {
    final followersScroll = state.scrollControllerFollowers
      ..removeListener(_listenerFollowersScroll);
    emit(state.copyWith(scrollControllerFollowers: followersScroll));
  }

  void _removeEventListenerFollowing(
    RemoveListenerFollowingEvent event,
    Emitter<GetFollowerOrFollowingState> emit,
  ) {
    final scroll = state.scrollControllerFollowing
      ..removeListener(_listenerFollowingScroll);
    emit(state.copyWith(scrollControllerFollowing: scroll));
  }

  ///ListenerVisitors============>
  void _addEventListenerVisitors(
    AddListenerVisitorsEvent event,
    Emitter<GetFollowerOrFollowingState> emit,
  ) {
    final visitScrollCtrl = state.scrollControllerVisitor
      ..addListener(_listenerVisitorScroll);
    emit(state.copyWith(scrollControllerVisitor: visitScrollCtrl));
  }

  void _listenerVisitorScroll() {
    handleScrollListener(
      controller: state.scrollControllerVisitor,
      currentPage: state.currentPageVisitor,
      lastPage: state.lastPageVisitor,
      fun: () {
        final int currentPage = state.currentPageVisitor + 1;
        emit(state.copyWith(currentPageVisitor: currentPage));
        add(const GetVisitorsEvent());
      },
    );
  }

  ///ListenerFriends============>
  void _addEventListenerFriends(
    AddListenerFriendsEvent event,
    Emitter<GetFollowerOrFollowingState> emit,
  ) {
    _friendsPagedByApp = event.refresh;
    final friendsScrollCtrl = state.scrollControllerFriends
      ..addListener(_listenerFriendsScroll);
    emit(state.copyWith(scrollControllerFriends: friendsScrollCtrl));
  }

  void _listenerFriendsScroll() {
    handleScrollListener(
      controller: state.scrollControllerFriends,
      currentPage: state.currentPageFriends,
      lastPage: state.lastPageFriends,
      fun: () {
        final int currentPage = state.currentPageFriends + 1;
        emit(state.copyWith(currentPageFriends: currentPage));
        add(GetFriendsEvent(refresh: _friendsPagedByApp));
      },
    );
  }

  ///ListenerFollowers============>
  void _addEventListenerFollowers(
    AddListenerFollowersEvent event,
    Emitter<GetFollowerOrFollowingState> emit,
  ) {
    final visitScrollCtrl = state.scrollControllerFollowers
      ..addListener(_listenerFollowersScroll);
    emit(state.copyWith(scrollControllerFollowers: visitScrollCtrl));
  }

  void _listenerFollowersScroll() {
    handleScrollListener(
      controller: state.scrollControllerFollowers,
      currentPage: state.currentPageFollowers,
      lastPage: state.lastPageFollowers,
      fun: () {
        final int currentPage = state.currentPageFollowers + 1;
        emit(state.copyWith(currentPageFollowers: currentPage));
        add(const GetFollowersEvent());
      },
    );
  }

  ///ListenerFollowing============>
  void _addEventListenerFollowing(
    AddListenerFollowingEvent event,
    Emitter<GetFollowerOrFollowingState> emit,
  ) {
    final visitScrollCtrl = state.scrollControllerFollowing
      ..addListener(_listenerFollowingScroll);
    emit(state.copyWith(scrollControllerFollowing: visitScrollCtrl));
  }

  void _listenerFollowingScroll() {
    handleScrollListener(
      controller: state.scrollControllerFollowing,
      currentPage: state.currentPageFollowing,
      lastPage: state.lastPageFollowing,
      fun: () {
        final int currentPage = state.currentPageFollowing + 1;
        emit(state.copyWith(currentPageFollowing: currentPage));
        add(const GetFollowersThemEvent());
      },
    );
  }

  /// Every entry of the person across the four lists (a flag changed in one list is changed in all of them: one person, one state).
  Iterable<UserModel> _entriesOf(String userId) sync* {
    for (final list in [state.getFollowing, state.getFollowers, state.getFriends, state.getVisitors]) {
      for (final u in list) {
        if ('${u.id}' == userId) yield u;
      }
    }
  }

  List<UserModel> _withFollow(List<UserModel> list, String userId, bool follow) =>
      [for (final u in list) '${u.id}' == userId ? u.withSocial(follow: follow) : u];

  /// I follow [event.userId]: his rows in the lists say "followed" at once, he joins the people I follow, and my number moves.
  /// A follow is about the follow rows alone: the friends are not touched.
  FutureOr<void> makeFollowLocally(MakeFollowLocallyEvent event, Emitter<GetFollowerOrFollowingState> emit) async {
    final id = event.userId;
    final already = _entriesOf(id).any((u) => u.isFollow);
    if (!already) updateMyDataModelCounts(isFollowAction: true);

    final person = state.getFollowing.firstWhereOrNull((u) => '${u.id}' == id) ?? _entriesOf(id).firstOrNull;
    final following = _withFollow(state.getFollowing, id, true);
    if (person != null && !following.any((u) => '${u.id}' == id)) following.insert(0, person.withSocial(follow: true));

    emit(state.copyWith(
      getFollowing: following,
      getFollowers: _withFollow(state.getFollowers, id, true),
      getFriends: _withFollow(state.getFriends, id, true),
      getVisitors: _withFollow(state.getVisitors, id, true),
    ));
  }

  /// I stopped following [event.userId]: he leaves the people I follow, his other rows say "follow" (back) again, and my number moves.
  /// His following me and our friendship stay as they are.
  FutureOr<void> makeUnfollowLocally(MakeUnfollowLocallyEvent event, Emitter<GetFollowerOrFollowingState> emit) async {
    final id = event.userId;
    final entries = _entriesOf(id).toList();
    final was = entries.isEmpty || state.getFollowing.any((u) => '${u.id}' == id) || entries.any((u) => u.isFollow);
    if (was) updateMyDataModelCounts(isUnfollowAction: true);

    emit(state.copyWith(
      getFollowing: [for (final u in state.getFollowing) if ('${u.id}' != id) u],
      getFollowers: _withFollow(state.getFollowers, id, false),
      getFriends: _withFollow(state.getFriends, id, false),
      getVisitors: _withFollow(state.getVisitors, id, false),
    ));
  }

  /// The friendship with [event.userId] ended: he leaves the friends and my friends number drops; the follow rows are not touched.
  FutureOr<void> makeUnfriendLocally(MakeUnfriendLocallyEvent event, Emitter<GetFollowerOrFollowingState> emit) async {
    final id = event.userId;
    if (!state.getFriends.any((u) => '${u.id}' == id)) return;
    final me = MyDataModel.getInstance();
    final friends = me.extras.integer('number_of_friends');
    MyDataModel.updateInstance(extras: me.extras.withValue('number_of_friends', friends > 0 ? friends - 1 : 0));
    publishMyCounts();
    emit(state.copyWith(getFriends: [for (final u in state.getFriends) if ('${u.id}' != id) u]));
  }

  void updateMyDataModelCounts({
    bool isUnfollowAction = false, // Whether the current action is a unfollow
    bool isFollowAction = false, // Whether the current action is a follow
  }) {
    final me = MyDataModel.getInstance();
    final numberOfFollowings = me.extras.integer('number_of_followings') +
        (isFollowAction ? 1 : 0) -
        (isUnfollowAction ? 1 : 0);

    MyDataModel.updateInstance(
      extras: me.extras
          .withValue('number_of_followings', numberOfFollowings < 0 ? 0 : numberOfFollowings),
    );
    publishMyCounts();
  }

  /// The counts on my own data changed: the screens that draw them redraw now.
  static void publishMyCounts() {
    if (di.isRegistered<FetchUserDataBloc>()) {
      di<FetchUserDataBloc>().add(UpdateLocalDataEvent(userEntity: MyDataModel.getInstance()));
    }
  }

  /// What the follow counts and the lists stood at, to come back to when the server refuses a change made ahead of its answer.
  static SocialSnapshot snapshotOf(GetFollowerOrFollowingState lists) {
    final extras = MyDataModel.getInstance().extras;
    return SocialSnapshot(
      lists: lists,
      followings: extras.integer('number_of_followings'),
      followers: extras.integer('number_of_fans'),
      friends: extras.integer('number_of_friends'),
    );
  }

  /// The app asks the four lists again by itself, so each ask says `refresh`: the server then keeps the red dots, which only a person
  /// opening a list clears. A list a person has on the screen is the exception: he is looking at it, so it asks as his opening did and
  /// the server moves its mark; when its answer is in, my data is asked again, so the dot a push raised for that list goes to the
  /// server's 0 and does not stay at 1.
  Future<void> _refreshLists(RefreshSocialListsEvent event, Emitter<GetFollowerOrFollowingState> emit) async {
    emit(state.copyWith(currentPageFriends: 1, currentPageFollowers: 1, currentPageFollowing: 1, currentPageVisitor: 1));
    final onScreen = <Future<void>>[];
    void ask<E extends BaseGetFollowerOrFollowingEvent>(
      int list,
      E Function(bool refresh) make,
      FutureOr<void> Function(E, Emitter<GetFollowerOrFollowingState>) read,
    ) {
      if (_onScreen.contains(list)) {
        onScreen.add(Future.sync(() => read(make(false), emit)));
      } else {
        add(make(true));
      }
    }

    ask(_friends, (refresh) => GetFriendsEvent(refresh: refresh), _getFriendsEvent);
    ask(_followers, (refresh) => GetFollowersEvent(refresh: refresh), _getFollowersEvent);
    ask(_following, (refresh) => GetFollowersThemEvent(refresh: refresh), _getFollowersThemEvent);
    ask(_visitors, (refresh) => GetVisitorsEvent(refresh: refresh), _getVisitors);

    if (onScreen.isEmpty) return;
    await Future.wait(onScreen);
    if (di.isRegistered<FetchUserDataBloc>()) di<FetchUserDataBloc>().add(const FetchMyDataEvent(isLoading: false));
  }

  void _restore(RestoreSocialEvent event, Emitter<GetFollowerOrFollowingState> emit) {
    final me = MyDataModel.getInstance();
    MyDataModel.updateInstance(
      extras: me.extras
          .withValue('number_of_followings', event.snapshot.followings)
          .withValue('number_of_fans', event.snapshot.followers)
          .withValue('number_of_friends', event.snapshot.friends),
    );
    publishMyCounts();
    emit(event.snapshot.lists);
  }

  @override
  Future<void> close() {
    state.controller.dispose();
    return super.close();
  }

  FutureOr<void> _removeUser(
    RemoveUserEvent event,
    Emitter<GetFollowerOrFollowingState> emit,
  ) {
    final String id = event.userId;

    List<UserModel> updatedFollowList = List.from(state.getFollowing);
    List<UserModel> updatedFollowersList = List.from(state.getFollowers);
    List<UserModel> updatedVistorList = List.from(state.getVisitors);
    List<UserModel> updatedFriendsList = List.from(state.getFriends);
    List<UserModel> updatedLocal = List.from(state.localSearch);
    updatedFollowList.removeWhere((e) => e.id.toString() == id);
    updatedFollowersList.removeWhere((e) => e.id.toString() == id);
    updatedVistorList.removeWhere((e) => e.id.toString() == id);
    updatedFriendsList.removeWhere((e) => e.id.toString() == id);
    updatedLocal.removeWhere((e) => e.id.toString() == id);

    emit(state.copyWith(
      getFriends: updatedFriendsList,
      getFollowers: updatedFollowersList,
      getFollowing: updatedFollowList,
      getVisitors: updatedVistorList,
      localSearch: updatedLocal,
    ));
  }
}
