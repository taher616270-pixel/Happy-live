import 'package:general/src/features/profile/profile_strings.dart';
import 'package:general/src/features/profile/profile_reads.dart';
import 'package:general/src/features/profile/social/social_time_since.dart';
import 'package:general/src/features/profile/social/social_user_fields.dart';
import 'package:general/src/features/profile/social/social_user.dart';
import 'package:general/src/features/profile/social/relation_type.dart';
import 'package:general/src/features/profile/social/social_strings.dart';
import 'package:general/src/features/profile/social/presentation/social_service.dart' show SocialTab;
import 'package:general/src/features/profile/social/social_routes.dart';
import 'package:general/src/features/profile/social/friend_requests/friend_requests_service.dart';
import 'package:general/src/features/profile/social/presentation/f_f_f_v/bloc/bloc_make_follow_unfollow/follow_bloc.dart';
import 'package:general/src/features/profile/social/presentation/f_f_f_v/bloc/bloc_make_follow_unfollow/follow_event.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/entities/user_entity.dart';
import 'package:general/src/core/base/user_fields.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/profile/social/presentation/f_f_f_v/bloc/bloc_get_f_f_f/get_follower_or_following_bloc.dart';
import 'package:general/src/features/profile/social/presentation/f_f_f_v/bloc/bloc_get_f_f_f/get_follower_or_following_event.dart';
import 'package:general/src/features/profile/social/presentation/f_f_f_v/bloc/bloc_get_f_f_f/get_follower_or_following_state.dart';

part '../components/tab_bar_view_body.dart';
part '../components/fffv_user_info_row.dart';
part '../components/friend_requests_action.dart';

class FFFScreen extends StatefulWidget {
  final int index;

  const FFFScreen({super.key, required this.index});

  @override
  State<FFFScreen> createState() => _FFFScreenState();
}

class _FFFScreenState extends State<FFFScreen> with TickerProviderStateMixin {
  final GetFollowerOrFollowingBloc _bloc = di<GetFollowerOrFollowingBloc>();

  bool _isInitial = true;

  @override
  void initState() {
    super.initState();
    // a person is looking at this list: a push that comes now asks it like an opening, so its red dot does not stay at 1
    _bloc.add(ListOnScreenEvent(widget.index));
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (_isInitial) {
        _isInitial = false;

        _bloc
            .add(ChangeAppBarTitleEvent(title: _getTitleByIndex(widget.index)));
        _handleEventsByIndex(widget.index);
      }
    });
  }

  @override
  void dispose() {
    if (!_bloc.isClosed) _bloc.add(ListOffScreenEvent(widget.index));
    super.dispose();
  }

  String _getTitleByIndex(int index) {
    switch (index) {
      case 0:
        return SocialStrings.myFollowing.tr();
      case 1:
        return SocialStrings.myFollowers.tr();
      case 2:
        return SocialStrings.friends.tr();
      case 3:
        return SocialStrings.visitors.tr();
      default:
        return '';
    }
  }

  void _handleEventsByIndex(int index) {
    switch (index) {
      case 0:
        _bloc.add(GetFollowersThemEvent(
            loading: _bloc.state.getFollowingRequest != RequestState.loaded));
        break;
      case 1:
        _bloc.add(GetFollowersEvent(
            loading: _bloc.state.getFollowersRequest != RequestState.loaded));
        break;
      case 2:
        _bloc.add(GetFriendsEvent(
            loading: _bloc.state.getFriendsRequest != RequestState.loaded));
        break;
      case 3:
        _bloc.add(GetVisitorsEvent(
            loading: _bloc.state.getVisitorsRequest != RequestState.loaded));
        break;
    }
  }

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<GetFollowerOrFollowingBloc, GetFollowerOrFollowingState>(
      bloc: _bloc,
      buildWhen: (prev, curr) =>
          prev.appBarTitle != curr.appBarTitle ||
          prev.getFollowingRequest != curr.getFollowingRequest ||
          prev.getFollowersRequest != curr.getFollowersRequest ||
          prev.getFriendsRequest != curr.getFriendsRequest ||
          prev.getVisitorsRequest != curr.getVisitorsRequest ||
          prev.getFollowers != curr.getFollowers ||
          prev.getFollowing != curr.getFollowing ||
          prev.getFriends != curr.getFriends ||
          prev.getVisitors != curr.getVisitors ||
          prev.isPaginatingFollowing != curr.isPaginatingFollowing ||
          prev.isPaginatingFollowers != curr.isPaginatingFollowers ||
          prev.isPaginatingFriends != curr.isPaginatingFriends ||
          prev.isPaginatingVisitors != curr.isPaginatingVisitors,
      builder: (context, state) {
        return AppScaffold(
          title: state.appBarTitle,
          actions: widget.index == SocialTab.friends.index ? const [FriendRequestsAction()] : const [],
          body: Column(
            children: [
              Expanded(
                child: (() {
                  switch (widget.index) {
                    case 0:
                      return AppAsyncView(
                        title: SocialStrings.titleFollowing.tr(),
                        subTitle: SocialStrings.subtitleFollowing.tr(),
                        reqState: state.getFollowingRequest,
                        onTap: () {
                          _bloc.add(const GetFollowersThemEvent(loading: true));
                        },
                        child: TabViewBody(
                          entity: state.getFollowing,
                          fType_: RelationType.following,
                          reqState: state.getFollowingRequest,
                          localList: state.localSearch,
                          isPaginating: state.isPaginatingFollowing,
                        ),
                      );
                    case 1:
                      return AppAsyncView(
                        title: SocialStrings.titleFollowers.tr(),
                        subTitle: SocialStrings.subtitleFollowers.tr(),
                        reqState: state.getFollowersRequest,
                        onTap: () {
                          _bloc.add(const GetFollowersEvent(loading: true));
                        },
                        child: TabViewBody(
                          entity: state.getFollowers,
                          fType_: RelationType.followers,
                          reqState: state.getFollowersRequest,
                          localList: state.localSearch,
                          isPaginating: state.isPaginatingFollowers,
                        ),
                      );
                    case 2:
                      return AppAsyncView(
                        title: SocialStrings.titleFriend.tr(),
                        subTitle: SocialStrings.subtitleFriend.tr(),
                        reqState: state.getFriendsRequest,
                        onTap: () {
                          _bloc.add(const GetFriendsEvent(loading: true));
                        },
                        child: TabViewBody(
                          entity: state.getFriends,
                          fType_: RelationType.friends,
                          reqState: state.getFriendsRequest,
                          localList: state.localSearch,
                          isPaginating: state.isPaginatingFriends,
                        ),
                      );
                    case 3:
                      return AppAsyncView(
                        title: SocialStrings.titleVisitors.tr(),
                        subTitle: SocialStrings.subtitleVisitors.tr(),
                        reqState: state.getVisitorsRequest,
                        onTap: () {
                          _bloc.add(const GetVisitorsEvent(loading: true));
                        },
                        child: TabViewBody(
                          entity: state.getVisitors,
                          fType_: RelationType.visitors,
                          reqState: state.getVisitorsRequest,
                          localList: state.localSearch,
                          isPaginating: state.isPaginatingVisitors,
                        ),
                      );
                    default:
                      return const SizedBox();
                  }
                }()),
              ),
            ],
          ),
        );
      },
    );
  }
}
