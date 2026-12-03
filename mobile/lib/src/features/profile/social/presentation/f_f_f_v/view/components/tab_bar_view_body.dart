part of 'package:general/src/features/profile/social/presentation/f_f_f_v/view/page/f_f_f_screen.dart';

class TabViewBody extends StatefulWidget {
  final List<UserEntity> entity;
  final List<UserEntity> localList;
  final RelationType fType_;
  final RequestState reqState;
  final bool isPaginating;

  const TabViewBody({
    super.key,
    required this.entity,
    required this.localList,
    required this.fType_,
    required this.reqState,
    this.isPaginating = false,
  });

  @override
  State<TabViewBody> createState() => _TabViewBodyState();
}

class _TabViewBodyState extends State<TabViewBody> {
  final _bloc = di<GetFollowerOrFollowingBloc>();

  @override
  void initState() {
    super.initState();
    _bloc.add(AddListenerFollowingEvent());
    _bloc.add(AddListenerFriendsEvent());
    _bloc.add(AddListenerFollowersEvent());
    _bloc.add(AddListenerVisitorsEvent());
  }

  @override
  void dispose() {
    _bloc.add(RemoveListenerFollowingEvent());
    _bloc.add(RemoveListenerFriendsEvent());
    _bloc.add(RemoveListenerFollowersEvent());
    _bloc.add(RemoveListenerVisitorsEvent());

    super.dispose();
  }

  /// The one width of the button next to a person. A tap changes its label (Follow back <-> Followed, Follow <-> Followed), and a button that
  /// hugs its label jumped by a few dp each time; every label it can show gets the width of the widest of them, in the language on screen.
  double _buttonWidth(BuildContext context) {
    final style = context.bodyMedium.copyWith(
      fontSize: AppButtonSize.sm.fontSize.sp,
      fontWeight: FontWeight.w600,
      fontFamily: 'AppFont',
      fontFamilyFallback: const ['sans-serif'],
    );
    var widest = 0.0;
    for (final label in [SocialStrings.followed, SocialStrings.followBack, ProfileStrings.follow, SocialStrings.unfriend]) {
      final painter = TextPainter(
        text: TextSpan(text: label.tr(), style: style),
        textDirection: Directionality.of(context),
        textScaler: MediaQuery.textScalerOf(context),
        maxLines: 1,
      )..layout();
      if (painter.width > widest) widest = painter.width;
      painter.dispose();
    }
    return widest.ceilToDouble() + 2 * AppButtonSize.sm.padding.w;
  }

  Widget _action(double width, String label, VoidCallback onPressed, {AppButtonVariant variant = AppButtonVariant.primary}) =>
      SizedBox(width: width, child: AppButton(label: label, variant: variant, size: AppButtonSize.sm, onPressed: onPressed));

  Future<void> _confirmUnfriend(BuildContext context, UserEntity person) async {
    final yes = await AppConfirmDialog.show(
      context,
      title: SocialStrings.unfriend.tr(),
      body: SocialStrings.unfriendAsk.tr(),
      confirmLabel: SocialStrings.unfriend.tr(),
      danger: true,
    );
    if (!yes || !context.mounted) return;
    final outcome = await di<FriendRequestsService>().unfriend(person.id.toString());
    if (!context.mounted) return;
    if (outcome.ok) {
      AppToast.success(context, SocialStrings.unfriended.tr());
    } else if (outcome.error != null) {
      AppToast.error(context, outcome.error!);
    }
  }

  @override
  Widget build(BuildContext context) {
    final buttonWidth = _buttonWidth(context);
    return RefreshIndicatorWidget(
      onRefresh: () async {
        if (widget.fType_ == RelationType.following) {
          di<GetFollowerOrFollowingBloc>().add(
            const GetFollowersThemEvent(loading: false),
          );
        } else if (widget.fType_ == RelationType.friends) {
          di<GetFollowerOrFollowingBloc>().add(
            const GetFriendsEvent(loading: false),
          );
        } else if (widget.fType_ == RelationType.followers) {
          di<GetFollowerOrFollowingBloc>().add(
            const GetFollowersEvent(loading: false),
          );
        } else if (widget.fType_ == RelationType.visitors) {
          di<GetFollowerOrFollowingBloc>().add(
            const GetVisitorsEvent(loading: false),
          );
        }
      },
      child: Column(
        children: [
          Expanded(
            child: ListView.separated(
              itemCount: widget.entity.length,
              padding: context.paddingSymmetric(vertical: 0, horizontal: 0),
              controller:
                  widget.fType_ == RelationType.following
                      ? _bloc.state.scrollControllerFollowing
                      : widget.fType_ == RelationType.followers
                      ? _bloc.state.scrollControllerFollowers
                      : widget.fType_ == RelationType.friends
                      ? _bloc.state.scrollControllerFriends
                      : _bloc.state.scrollControllerVisitor,
              separatorBuilder: (context, index) => const AppDivider(thickness: 0.5),
              itemBuilder: (context, index) {
                final person = widget.entity[index];
                return FFFVUserInfoRow(
                  user: person,
                  endIcon: widget.fType_ == RelationType.visitors
                      ? TextWidget(
                          timeDifference(_bloc.state.getVisitors[index].visitTime.toString()),
                          style: context.bodyMedium.size(12).colorExt(AppRole.textSecondary),
                        )
                      : widget.fType_ == RelationType.friends
                          ? _action(
                              buttonWidth,
                              SocialStrings.unfriend.tr(),
                              () => _confirmUnfriend(context, person),
                              variant: AppButtonVariant.secondary,
                            )
                          : person.isFollow
                              ? _action(
                                  buttonWidth,
                                  SocialStrings.followed.tr(),
                                  () => di<FollowBloc>().add(UnFollowEvent(userId: person.id.toString())),
                                  variant: AppButtonVariant.secondary,
                                )
                              : _action(
                                  buttonWidth,
                                  (widget.fType_ == RelationType.followers ? SocialStrings.followBack : ProfileStrings.follow).tr(),
                                  () => di<FollowBloc>().add(FollowEvent(userEntity: person)),
                                ),
                );
              },
            ),
          ),
          if (widget.isPaginating) const AppLoading.inline(),
        ],
      ),
    );
  }
}
