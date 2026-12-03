import 'dart:async';
import 'package:general/src/features/profile/social/friend_requests/friend_requests_service.dart';
import 'package:general/src/features/profile/profile_places.dart';
import 'package:general/src/features/profile/profile_strings.dart';
import 'package:general/src/features/profile/social/social_strings.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/profile/presentation/common/profile_block_flow.dart';
import 'package:general/src/core/entities/user_entity.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/profile/presentation/profile/view/widgets/f_f_f_body.dart';
import 'package:general/src/features/profile/presentation/visitor_profile/widgets/visitor_profile_header.dart';
import 'package:general/src/features/profile/presentation/visitor_profile/widgets/visitor_action_bar.dart';
import 'package:general/src/features/profile/presentation/visitor_profile/widgets/visitor_relation_tab.dart';
import 'package:general/src/features/profile/presentation/visitor_profile/widgets/visitor_honor_tab.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';

class VisitorProfilePage extends StatefulWidget {
  final UserEntity? userData;
  final String? userId;

  const VisitorProfilePage({
    super.key,
    this.userData,
    this.userId,
  });

  /// The user id of the profile currently open on screen (empty when none).
  /// Single source of truth used by deep-link handling to avoid re-opening the
  /// same profile.
  static String currentUserId = '';

  @override
  State<VisitorProfilePage> createState() =>
      _VisitorProfilePageState();
}

class _VisitorProfilePageState extends State<VisitorProfilePage>
    with TickerProviderStateMixin {
  bool isMyProfile = true;
  late final TabController _tabController;

  /// Tabs other features contribute (reels...), after general and moments.
  final List<UserProfileSection> _extraTabs = userProfileSections
      .visible()
      .where((e) => e.placement == UserProfilePlacement.tab)
      .toList();
  late final FetchUserDataBloc fetchUserDataBloc;

  /// The visited user's presence, from the chat feature when it is installed.
  /// Watched here (not in the header) so it is released when the page goes.
  ValueListenable<Map<String, Object?>>? _presence;

  /// Profile user id resolved in initState; used by the lazy per-tab loaders.
  String? _profileUserId;

  /// Guards so each tab's network data is fetched only once on first selection.

  /// Set when the DI lookups in initState failed (container reset race). build()
  /// renders an empty scaffold and the screen pops on the next frame.
  bool _initFailed = false;

  @override
  void initState() {
    super.initState();
    // A container reset mid-navigation makes these lookups throw: a half-initialized screen pops instead of crashing.
    try {
      fetchUserDataBloc = di<FetchUserDataBloc>();
    } catch (_) {
      _initFailed = true;
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (mounted) Navigator.of(context).maybePop();
      });
      // Tab controller still needs to exist for dispose()/build() safety.
      _tabController = TabController(length: 1 + _extraTabs.length, vsync: this);
      return;
    }

    _tabController = TabController(length: 1 + _extraTabs.length, vsync: this);

    if (widget.userId == null) {
      isMyProfile = true;
      final ownId = widget.userData?.id ?? MyDataModel.getInstance().id;
      _profileUserId = (ownId != null && ownId != 0) ? '$ownId' : null;
    } else {
      isMyProfile = false;
      VisitorProfilePage.currentUserId = widget.userId ?? '';
      _profileUserId = '${widget.userId}';
    }

    final presenceId = _profileUserId;
    final chatPresence = Places.entry('chats.presence', 'chats');
    if (!isMyProfile && presenceId != null && chatPresence != null) {
      _presence = chatPresence
          .get<ValueListenable<Map<String, Object?>> Function(String)>('watch')
          ?.call(presenceId);
    }

    // Network work starts after the first frame, so the page paints before it.
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      final id = _profileUserId;
      if (id == null) return;

      if (!isMyProfile) {
        fetchUserDataBloc
            .add(FetchUserEvent(userId: id, query: const {'is_visit': 'true'}));
      }
    });
  }

  /// The user this page shows. The bloc is one for the whole app and still holds the last person visited, so what is held counts only
  /// when it is this page's person; otherwise nothing is drawn of him until his own answer comes.
  UserEntity? _visitedUser(FetchUserDataState s) {
    final held = s.otherUserEntity;
    return held != null && '${held.id}' == '${widget.userId}' ? held : null;
  }

  RequestState _visitedRequest(FetchUserDataState s) =>
      s.reqStateUser.isLoaded && _visitedUser(s) == null ? RequestState.loading : s.reqStateUser;

  /// What the "more" button can do here: unfriend and block.
  void _showMoreOptions(BuildContext context, UserEntity? user) {
    final userId = '${user?.id ?? 0}';
    showAppOptionsSheet(
      context,
      options: [
        if (di<FriendRequestsService>().relationOf(userId).value.state == FriendState.friends)
          AppSheetOption(
            icon: Icons.person_remove_outlined,
            label: SocialStrings.unfriend.tr(),
            danger: true,
            onTap: () => _confirmUnfriend(userId),
          ),
        AppSheetOption(
          icon: Icons.block,
          label: ProfileStrings.addToBlacklist.tr(),
          danger: true,
          onTap: () => _confirmBlock(userId),
        ),
      ],
    );
  }

  /// Ending a friendship asks once first; only the friendship ends (the follows stay) and the bar below follows the new state.
  Future<void> _confirmUnfriend(String userId) async {
    final page = context;
    final yes = await AppConfirmDialog.show(
      page,
      title: SocialStrings.unfriend.tr(),
      body: SocialStrings.unfriendAsk.tr(),
      confirmLabel: SocialStrings.unfriend.tr(),
      danger: true,
    );
    if (!yes || !page.mounted) return;
    final outcome = await di<FriendRequestsService>().unfriend(userId);
    if (!page.mounted) return;
    if (outcome.ok) {
      AppToast.success(page, SocialStrings.unfriended.tr());
    } else if (outcome.error != null) {
      AppToast.error(page, outcome.error!);
    }
  }

  /// The personal block is not gated by the anti-ban pack: that pack protects only from a block in the feature that has it. It asks once first.
  Future<void> _confirmBlock(String userId) => ProfileBlockFlow.confirmAndRun(context, userId);

  /// Tab label: the section's own titleKey, else a known label until each
  /// owner adds one.
  String _tabTitle(UserProfileSection tab) =>
      tab.titleKey ??
      const {
        'reels': ProfileStrings.reels,
      }[tab.id] ??
      tab.id;

  final ValueNotifier<bool> _scrolled = ValueNotifier<bool>(false);

  /// A pull down: asks again for what the page shows and waits for the answer.
  Future<void> _refresh() {
    final id = _profileUserId;
    final done = Completer<void>();
    if (isMyProfile) {
      fetchUserDataBloc.add(FetchMyDataEvent(isLoading: false, done: done));
    } else if (id != null) {
      // a pull down is the same visit seen again, not a new one: it carries no visit mark
      fetchUserDataBloc.add(FetchUserEvent(userId: id, isLoading: false, done: done));
    } else {
      return Future<void>.value();
    }
    return done.future.timeout(const Duration(seconds: 15), onTimeout: () {});
  }

  /// "Try again" of the error view: asks again for what the page shows.
  void _retry() {
    final id = _profileUserId;
    if (isMyProfile) {
      fetchUserDataBloc.add(const FetchMyDataEvent(isLoading: false));
    } else if (id != null) {
      fetchUserDataBloc.add(FetchUserEvent(userId: id, query: const {'is_visit': 'true'}));
    }
  }

  @override
  void dispose() {
    _scrolled.dispose();
    _tabController.dispose();
    VisitorProfilePage.currentUserId = "";
    final presenceId = _profileUserId;
    if (_presence != null && presenceId != null) {
      Places.entry('chats.presence', 'chats')?.get<void Function(String)>('release')?.call(presenceId);
    }
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    // The lookups failed in initState (container reset): nothing is drawn and the post-frame callback pops the route.
    if (_initFailed) {
      return const Scaffold(backgroundColor: ColorManager.transparent);
    }
    return BackgroundImgWidget(
      child: Scaffold(
        backgroundColor: ColorManager.transparent,
        body: Container(
          // The page's own full-bleed fill, or none while the chosen top bar is behind it.
          decoration: BoxDecoration(
            gradient: BackgroundImgWidget.pageGradientUnderHeaderBand(
              ColorManager.bodyBackgroundGradient,
            ),
          ),
          child: BlocBuilder<FetchUserDataBloc, FetchUserDataState>(
          bloc: isMyProfile ? di<FetchUserDataBloc>() : fetchUserDataBloc,
          buildWhen: (prev, curr) =>
              prev.reqState != curr.reqState ||
              prev.reqStateUser != curr.reqStateUser ||
              prev.userEntity != curr.userEntity ||
              prev.otherUserEntity != curr.otherUserEntity,
          builder: (context, state) {
            final reqState = isMyProfile ? state.reqState : _visitedRequest(state);
            // The own profile follows the signed-in user's data, so what the editor just saved shows when it closes.
            final mine = state.userEntity;
            final user = isMyProfile
                ? (mine == null ? widget.userData : MyDataModel.getInstance().convertMyDataEntityToUserEntity(mine))
                : _visitedUser(state);
            final userId = isMyProfile
                ? user?.id.toString() ?? ''
                : widget.userId ?? '';

            final Widget header = Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Stack(
                          children: [
                            VisitorProfileHeader(
                              user: user,
                              isMyProfile: isMyProfile,
                              presence: _presence,
                            ),
                            Positioned(
                              top: MediaQuery.of(context).padding.top + 8,
                              left: 8.w,
                              right: 8.w,
                              child: Row(
                                children: [
                                  AppIconButton(
                                    onPressed: () => Navigator.pop(context),
                                    icon: Icons.arrow_back_ios,
                                    color: AppRole.onDark,
                                    size: 20.sp,
                                    semanticLabel:
                                        MaterialLocalizations.of(context)
                                            .backButtonTooltip,
                                  ),
                                  const Spacer(),
                                  // After the Spacer, at the far end of the bar; edit and more are mutually exclusive.
                                  if (isMyProfile)
                                    AppIconButton(
                                      onPressed: () => openProfileEditor(context),
                                      icon: Icons.edit_outlined,
                                      color: AppRole.onDark,
                                      size: 22.sp,
                                      semanticLabel:
                                          ProfileStrings.editProfile.tr(),
                                    ),
                                  if (!isMyProfile && user?.id != null && user!.id != 0)
                                    AppIconButton(
                                      onPressed: () => _showMoreOptions(context, user),
                                      icon: Icons.more_vert,
                                      color: AppRole.onDark,
                                      size: 24.sp,
                                      semanticLabel: StringManager.more.tr(),
                                    ),
                                ],
                              ),
                            ),
                          ],
                        ),

                        Container(
                          decoration: BoxDecoration(
                            gradient: ColorManager.bodyBackgroundGradient,
                          ),
                          padding: EdgeInsets.symmetric(
                              horizontal: 16.w, vertical: 12.h),
                          child: FFLFBody(
                            isMyProfile: isMyProfile,
                            data: user,
                            textColor: ColorManager.textPrimary,
                          ),
                        ),
                      ],
                    );

            return Stack(
              children: [
            AppAsyncView(
              reqState: reqState,
              title: '',
              subTitle: '',
              onTap: _retry,
              child: RefreshIndicatorWidget(
                onRefresh: _refresh,
                notificationPredicate: (n) => n.metrics.axis == Axis.vertical && n.depth <= 2,
                // Without tabs the page is one scroll: the header and the general part under it, which are still when they fit the screen
                // (a short page does not slide away), and the pull down still asks again.
                child: NotificationListener<ScrollNotification>(
                onNotification: (n) {
                  if (n.metrics.axis == Axis.vertical && n.depth <= 1) _scrolled.value = n.metrics.pixels > 8;
                  return false;
                },
                child: _extraTabs.isEmpty
                ? CustomScrollView(
                    physics: const AlwaysScrollableScrollPhysics(parent: ClampingScrollPhysics()),
                    slivers: [
                      SliverToBoxAdapter(child: header),
                      SliverToBoxAdapter(child: _GeneralTab(user: user, userId: userId, scrolls: false)),
                    ],
                  )
                : NestedScrollView(
                headerSliverBuilder: (context, innerBoxIsScrolled) => [
                  SliverToBoxAdapter(
                    child: header,
                  ),

                  if (_extraTabs.isNotEmpty)
                  SliverPersistentHeader(
                    pinned: true,
                    delegate: _StickyTabBarDelegate(
                      AppTabBar(
                        controller: _tabController,
                        labels: [
                          ProfileStrings.profileTabGeneral.tr(),
                          for (final tab in _extraTabs) _tabTitle(tab).tr(),
                        ],
                      ),
                    ),
                  ),
                ],
                body: AppTabPages(
                  controller: _tabController,
                  children: [
                    _GeneralTab(
                      user: user,
                      userId: userId,
                    ),
                    for (final tab in _extraTabs) tab.build(context, UserProfileSubject(id: userId, name: user?.name, image: user?.profile?.image)),
                  ],
                ),
              ),
              ),
              ),
            ),
            // What scrolls away never shows through the status bar: once the page has moved, a band of the page's own colour sits over it.
            PositionedDirectional(
              top: 0,
              start: 0,
              end: 0,
              height: MediaQuery.of(context).padding.top,
              child: ValueListenableBuilder<bool>(
                valueListenable: _scrolled,
                builder: (_, scrolled, __) => IgnorePointer(child: scrolled ? ColoredBox(key: const ValueKey('status-bar-cover'), color: ColorManager.scaffoldBg) : const SizedBox.shrink()),
              ),
            ),
            // The header holds the back button once the profile is on screen; until then (loading, failed, banned) this one is the way out.
            if (!reqState.isLoaded)
              PositionedDirectional(
                top: MediaQuery.of(context).padding.top + 8,
                start: 8.w,
                child: AppIconButton(
                  onPressed: () => Navigator.pop(context),
                  icon: Icons.arrow_back_ios,
                  color: PageHeaderPaint.onBand,
                  size: 20.sp,
                  semanticLabel: MaterialLocalizations.of(context).backButtonTooltip,
                ),
              ),
              ],
            );
          },
        ),
        ),
        bottomNavigationBar: isMyProfile
            ? null
            : BlocBuilder<FetchUserDataBloc, FetchUserDataState>(
                bloc: fetchUserDataBloc,
                buildWhen: (prev, curr) =>
                    prev.reqStateUser != curr.reqStateUser ||
                    prev.otherUserEntity != curr.otherUserEntity,
                builder: (context, state) {
                  if (!_visitedRequest(state).isLoaded) {
                    return const SizedBox.shrink();
                  }
                  return VisitorActionBar(user: _visitedUser(state));
                },
              ),
      ),
    );
  }
}

/// تاب عام — bio + supporters/CP + honors/badges/gifts all in one scroll.
class _GeneralTab extends StatelessWidget {
  final UserEntity? user;
  final String userId;

  /// False when the page around it scrolls (the tab then only lays its blocks out).
  final bool scrolls;

  const _GeneralTab({
    required this.user,
    required this.userId,
    this.scrolls = true,
  });

  @override
  Widget build(BuildContext context) {
    // A SingleChildScrollView with a Column (not a ListView): the nested shrink-wrapped lists need a bounded height.
    final padding = EdgeInsets.symmetric(horizontal: AppSpace.lg.w, vertical: AppSpace.md.h);
    final blocks = Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (user?.bio != null && user!.bio!.isNotEmpty)
            AppCard(
              margin: EdgeInsets.only(bottom: AppSpace.md.h),
              padding: EdgeInsets.all(AppSpace.lg.r),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(ProfileStrings.personalProfile.tr(), style: context.bodyMedium.size(13).colorExt(AppRole.textSecondary)),
                  8.hBox,
                  Text(user!.bio!, textAlign: TextAlign.start, style: context.bodyMedium.size(15).w500.colorExt(AppRole.textPrimary)),
                  if ((user?.profile?.joinedAt ?? '').isNotEmpty) ...[
                    8.hBox,
                    _JoinedLine(date: user!.profile!.joinedAt!),
                  ],
                ],
              ),
            )
          else if ((user?.profile?.joinedAt ?? '').isNotEmpty)
            Padding(
              padding: EdgeInsets.only(bottom: AppSpace.md.h),
              child: _JoinedLine(date: user!.profile!.joinedAt!),
            ),
        // the blocks the features register (family, supporters, couple...)
        VisitorRelationTab(user: user),
          VisitorHonorTab(
            userId: userId,
          ),
        ],
      );
    if (!scrolls) return Padding(padding: padding, child: blocks);
    return SingleChildScrollView(
      physics: const AlwaysScrollableScrollPhysics(),
      key: const PageStorageKey('visitor_general_tab'),
      padding: padding,
      child: blocks,
    );
  }
}

/// "Joined on <date>": one quiet line, drawn from the start edge.
class _JoinedLine extends StatelessWidget {
  const _JoinedLine({required this.date});

  final String date;

  @override
  Widget build(BuildContext context) => Align(
        alignment: AlignmentDirectional.centerStart,
        child: Text(
          ProfileStrings.joinedOn.tr(namedArgs: {'date': date}),
          style: context.bodyMedium.size(13).colorExt(AppRole.textSecondary),
        ),
      );
}

/// Sticky tab bar delegate
class _StickyTabBarDelegate extends SliverPersistentHeaderDelegate {
  final AppTabBar tabBar;

  _StickyTabBarDelegate(this.tabBar);

  @override
  double get minExtent => tabBar.preferredSize.height;

  @override
  double get maxExtent => tabBar.preferredSize.height;

  @override
  Widget build(
      BuildContext context, double shrinkOffset, bool overlapsContent) {
    return Container(
      color: ColorManager.surfaceCardColor,
      child: tabBar,
    );
  }

  @override
  bool shouldRebuild(_StickyTabBarDelegate oldDelegate) => false;
}
