import 'package:general/src/features/family/family_user_fields.dart';
import 'package:general/src/features/family/family_strings.dart';
import 'package:general/src/features/family/family_assets.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/family/family.dart';

import 'package:general/src/features/family/pop_up_item_widget.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';
import 'package:general/src/features/family/family_routes.dart';

part 'components/admins_and_members_body.dart';

part 'components/dialog_exit_family.dart';

part 'components/family_level_body.dart';

part 'components/header_body.dart';

part 'components/more_icon_body.dart';

/// The status bar icons against the colour the bar sits on: light icons on a dark bar, dark icons on a light one.
SystemUiOverlayStyle _statusIcons(Color barColor) {
  final bool darkBar = ThemeData.estimateBrightnessForColor(barColor) == Brightness.dark;
  return SystemUiOverlayStyle(
    statusBarColor: ColorManager.transparent,
    statusBarIconBrightness: darkBar ? Brightness.light : Brightness.dark,
    statusBarBrightness: darkBar ? Brightness.dark : Brightness.light,
  );
}

class FamilyScreen extends StatefulWidget {
  final String familyId;

  const FamilyScreen({super.key, required this.familyId});

  @override
  State<FamilyScreen> createState() => _FamilyScreenState();
}

class _FamilyScreenState extends State<FamilyScreen> {
  final ScrollController _scrollController = ScrollController();
  bool _showTitle = false;
  final ShowFamilyBloc _showFamilyBloc = di<ShowFamilyBloc>();
  final ExitFamilyBloc _exitFamilyBloc = di<ExitFamilyBloc>();

  @override
  void initState() {
    _showFamilyBloc.add(ShowFamilyEvent(familyId: widget.familyId));

    di<JoinFamilyBloc>().add(const ResetJoinFamilyEvent());
    _scrollController.addListener(() {
      if (_scrollController.offset > 200 && !_showTitle) {
        setState(() {
          _showTitle = true;
        });
      } else if (_scrollController.offset <= 200 && _showTitle) {
        setState(() {
          _showTitle = false;
        });
      }
    });

    super.initState();
  }

  @override
  void dispose() {
    _scrollController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return BlocListener<DeleteFamilyBloc, DeleteFamilyState>(
      bloc: di<DeleteFamilyBloc>(),
      listener: (context, state) {
        if (state.reqState.isLoaded) {
          AppToast.success(context, state.message ?? "");
          di<FetchUserDataBloc>().add(const FetchMyDataEvent(isLoading: false));
          Navigator.pushNamedAndRemoveUntil(
              context, Routes.layout, (route) => false);
        } else if (state.reqState.isError) {
          AppToast.error(context, state.errorMsg ?? "");
        }
      },
      child: BlocListener<JoinFamilyBloc, BaseJoinFamilyState>(
        bloc: di<JoinFamilyBloc>(),
        listener: (context, state) {
          if (state.reqState.isLoaded) {
            AppToast.success(context, state.message ?? '');
          } else if (state.reqState.isError) {
            AppToast.error(context, state.errorMsg ?? '');
          }
        },
        child: BlocListener<ExitFamilyBloc, ExitFamilyState>(
          bloc: _exitFamilyBloc,
          listener: (context, state) {
            if (state.reqState.isLoaded) {
              AppToast.success(context, state.message ?? "");
              di<FetchUserDataBloc>()
                  .add(const FetchMyDataEvent(isLoading: false));
              Navigator.pop(context);
            } else if (state.reqState.isError) {
              AppToast.error(context, state.error ?? "");
            }
          },
          child: BlocBuilder<ShowFamilyBloc, ShowFamilyState>(
              bloc: _showFamilyBloc,
              buildWhen: (prev, curr) => prev.reqState != curr.reqState || prev.showFamilyEntity != curr.showFamilyEntity,
              builder: (context, state) {
                return AppScaffold(
                  // opaque: the panel's body background is transparent when it has an image, and the carousel behind the page showed in the status bar
                  backgroundColor: AppRole.surface,
                  // the loaded page draws its own bar (the pinned SliverAppBar with the one back arrow); the scaffold's is for loading / error
                  showAppBar: !state.reqState.isLoaded,
                  body: AppAsyncView(
                    reqState: state.reqState,
                    title: StringManager.someThingWentWrong.tr(),
                    subTitle: StringManager.noDataYet.tr(),
                    onTap: () => _showFamilyBloc.add(ShowFamilyEvent(familyId: widget.familyId)),
                    child: NestedScrollView(
                      physics: const AlwaysScrollableScrollPhysics(),
                      controller: _scrollController,
                      headerSliverBuilder: (context, innerBoxIsScrolled) => [
                        _bar(context, state),
                      ],
                      body: _content(context, state),
                    ),
                  ),
                  bottomNavigationBar: _joinBar(context, state),
                );
              }),
        ),
      ),
    );
  }

  Widget _bar(BuildContext context, ShowFamilyState state) {
    // pinned over the scrolled page the bar is the page header every screen wears (the theme's gradient and ink); over the cover it stays the page surface
    final PageHeaderPaint? paint = _showTitle ? PageHeaderPaint.of(ColorManager.palette.isDark ? Brightness.dark : Brightness.light) : null;
    final Color pinnedBg = !_showTitle ? AppRole.surface : (paint != null ? ColorManager.transparent : (AppRole.bar.a == 0 ? AppRole.surface : AppRole.bar));
    final Color pinnedInk = paint?.ink ?? AppRole.onBar;
    return SliverAppBar(
      pinned: true,
      expandedHeight: ScreenUtil().screenHeight * 0.35,
      automaticallyImplyLeading: false,
      // the bar is the page surface in both states (over the cover and pinned): the clock and the icons take the opposite look
      systemOverlayStyle: paint?.overlay ?? _statusIcons(pinnedBg == ColorManager.transparent ? AppRole.surface : pinnedBg),
      backgroundColor: pinnedBg,
      scrolledUnderElevation: 0,
      // pinned over the scrolled content: a 1px edge, so the content is cut by a line and not by a bare step
      shape: _showTitle == true && paint == null ? Border(bottom: BorderSide(color: AppRole.border)) : null,
      // the title capsule is as high as the two 40dp discs beside it
      title: _title(context, pinnedInk),
      // over the cover picture the kit's cover disc (the same as the menu button on the other side); on the page surface plain
      leading: AppIconButton(
        key: const ValueKey('family_back_button'),
        onCover: _showTitle != true,
        onPressed: () => Navigator.pop(context),
        semanticLabel: MaterialLocalizations.of(context).backButtonTooltip,
        child: BackChevron(
          size: 18.5.h,
          color: _showTitle == true ? pinnedInk : AppRole.onCover,
        ),
      ),
      centerTitle: true,
      actions: [
        if (state.showFamilyEntity != null)
          MoreIconBody(
            onCover: _showTitle != true,
            iconColor: (_showTitle == true)
                ? pinnedInk
                : AppRole.onDark,
            familyEntity: state.showFamilyEntity,
            isNewRequest:
                (state.showFamilyEntity!.numOfRequests !=
                    0),
          ),
      ],
      flexibleSpace: _cover(context, state, paint),
    );
  }

  Widget _title(BuildContext context, Color pinnedInk) {
    return DecoratedBox(
      decoration: BoxDecoration(
        color: _showTitle == true ? ColorManager.transparent : AppRole.coverScrimStrong,
        border: _showTitle == true ? null : Border.all(color: AppRole.coverScrimBorder),
        borderRadius: BorderRadius.circular(AppRadius.full.r),
      ),
      child: Container(
        key: const ValueKey('family_title_capsule'),
        height: 40,
        alignment: Alignment.center,
        padding: context.paddingSymmetric(horizontal: AppSpace.md),
        child: TextWidget(
          FamilyStrings.family.tr(),
          style: context.bodyLarge.w600.colorExt(
              (_showTitle == true)
                  ? pinnedInk
                  : AppRole.onDark),
        ),
      ),
    );
  }

  Widget _cover(BuildContext context, ShowFamilyState state, PageHeaderPaint? paint) {
    return Stack(
      fit: StackFit.expand,
      children: [
        FlexibleSpaceBar(
          background: SizedBox(
            width: ScreenUtil().screenWidth,
            height: ScreenUtil().screenHeight * 0.43,
            // the cover starts under the status bar: that band is the opaque page surface, whatever the picture holds
            child: Column(
              children: [
                ColoredBox(
                  key: const ValueKey('family_status_band'),
                  color: AppRole.surface,
                  child: SizedBox(width: double.infinity, height: MediaQuery.paddingOf(context).top),
                ),
                Expanded(
                  child: ImageViewWidget(
                    url: EndPoints.getImage(state.showFamilyEntity?.img ?? ''),
                    width: ScreenUtil().screenWidth,
                    boxFit: BoxFit.cover,
                  ),
                ),
              ],
            ),
          ),
        ),
        if (paint != null) DecoratedBox(key: const ValueKey('page_header_fill'), decoration: BoxDecoration(gradient: paint.gradient)),
      ],
    );
  }

  Widget _content(BuildContext context, ShowFamilyState state) {
    return RefreshIndicatorWidget(
      onRefresh: () async {
        _showFamilyBloc
            .add(ShowFamilyEvent(familyId: widget.familyId));
      },
      child: ListView(
        padding: EdgeInsets.zero,
        children: [
          _HeaderBody(
            familyEntity: state.showFamilyEntity,
            exitFamilyBloc: _exitFamilyBloc,
            showFamilyBloc: _showFamilyBloc,
            familyId: widget.familyId,
          ),
          Container(
            padding: context.paddingAll(AppSpace.lg),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                IndicatorRowWidget(
                  title:
                      '${FamilyStrings.familyMember.tr()} (${((state.showFamilyEntity?.members?.length ?? 0) + 1)}/${state.showFamilyEntity?.maxNumOfMembers})',
                  onTap: () => Navigator.pushNamed(
                    context,
                    FamilyRoutes.familyMembers,
                    arguments: MemberFamilyParam(
                      owner: state.showFamilyEntity!
                          .memberFamilyEntity!,
                      familyId: state.showFamilyEntity!.id!,
                    ),
                  ),
                ),
                AppSpace.sm.hBox,
                _AdminsAndMembersBody(
                    showFamilyEntity: state.showFamilyEntity),
              ],
            ),
          ),
        ],
      ),
    );
  }

  /// The join button, for a user with no family only.
  Widget _joinBar(BuildContext context, ShowFamilyState state) {
    return (MyDataModel.getInstance().familyId ==
                0 ||
            MyDataModel.getInstance().familyId == null)
        ? (state.reqState.isLoading
                  ? const SizedBox()
                  : Padding(
                      padding: context.paddingOnly(
                          start: AppSpace.xxl, end: AppSpace.xxl, top: AppSpace.sm, bottom: AppSpace.xs),
                      child: BlocBuilder<JoinFamilyBloc,
                          BaseJoinFamilyState>(
                        bloc: di<JoinFamilyBloc>(),
                        buildWhen: (prev, curr) => prev.reqState != curr.reqState,
                        builder: (context, joinState) {
                          return AppButton.styled(
                            isLoading:
                                joinState.reqState.isLoading,
                            onPressed: (joinState
                                        .reqState.isLoaded ||
                                    state.showFamilyEntity
                                            ?.requested ==
                                        true)
                                ? () {}
                                : () {
                                    if (!di<JoinFamilyBloc>()
                                        .state
                                        .reqState
                                        .isLoading) {
                                      di<JoinFamilyBloc>().add(
                                        JoinFamilyEvent(
                                          familyId:
                                              (di<ShowFamilyBloc>()
                                                          .state
                                                          .showFamilyEntity
                                                          ?.id ??
                                                      0)
                                                  .toString(),
                                        ),
                                      );
                                    }
                                  },
                            height: 50.h,
                            radius: 30.r,
                            backgroundColor:
                                (joinState.reqState.isLoaded ||
                                        state.showFamilyEntity
                                                ?.requested ==
                                            true)
                                    ? AppRole.textSecondary
                                        .withValues(alpha: 0.5)
                                    : ColorManager.primary,
                            title: (joinState.reqState.isLoaded ||
                                    state.showFamilyEntity
                                            ?.requested ==
                                        true)
                                ? FamilyStrings.yourRequestIsUnderReview
                                    .tr()
                                : FamilyStrings.join.tr(),
                          );
                        },
                      ),
                    ))
        : const SizedBox();
  }
}
