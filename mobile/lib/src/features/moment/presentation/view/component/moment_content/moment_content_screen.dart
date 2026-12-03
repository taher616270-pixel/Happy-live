import 'package:general/src/features/moment/presentation/view/component/moment_header_pill.dart';
import 'package:general/src/core/base/typed_text_check.dart';
import 'package:general/src/features/moment/domain/moment_ownership.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/moment/moment_strings.dart';
import 'package:general/src/features/moment/moment_assets.dart';
import 'package:general/src/features/moment/domain/entities/moment_requests.dart';
import 'package:general/src/features/moment/data/moment_end_points.dart';
import 'package:general/src/core/services/dynamic_link_handler.dart';
import 'package:general/src/features/moment/presentation/moment_gift_sent.dart';
import 'package:general/src/features/moment/presentation/moment_gift_transport.dart';
import 'package:general/src/features/animated_media/widgets/show_svga.dart';
import 'package:general/src/features/moment/moment.dart';
import 'package:general/src/features/moment/presentation/bloc/moment_gift_bloc/moment_gift_bloc.dart';
import 'package:general/src/features/moment/presentation/bloc/moment_likes_bloc/get_moment_likes_event.dart';
import 'package:general/src/features/moment/presentation/bloc/moment_likes_bloc/moment_likes_bloc_bloc.dart';
import 'package:general/src/features/moment/presentation/view/component/gift_list/gift_list.dart';
import 'package:general/src/features/moment/presentation/moment_share.dart';

import '../../../../../../core/index.dart';
import '../../widgets/moment_comments_view.dart';
import '../../widgets/moment_content_item.dart';
import '../../widgets/moment_likes_view.dart';
import '../report_moment/report_moment_dialog.dart';

class MomentContentParameter {
  final int momentId;
  final int currentMomentIndex;
  final MomentEntity currentMoment;
  final MomentType type;
  final MomentBloc momentBloc;

  const MomentContentParameter(
      {required this.momentId,
      required this.type,
      required this.currentMoment,
      required this.momentBloc,
      required this.currentMomentIndex});
}

class MomentContentScreen extends StatefulWidget {
  final int momentId;
  final int currentMomentIndex;
  final MomentEntity currentMoment;
  final MomentType type;
  final MomentBloc momentBloc;

  const MomentContentScreen(
      {super.key,
      required this.momentId,
      required this.type,
      required this.currentMoment,
      required this.currentMomentIndex,
      required this.momentBloc});

  static String currentMomentId = "";

  @override
  State<MomentContentScreen> createState() => _MomentContentScreenState();
}

class _MomentContentScreenState extends State<MomentContentScreen>
    with TickerProviderStateMixin {
  TextEditingController controller = TextEditingController();

  /// The comment on its way: the field keeps it until the server takes it, so a refusal loses nothing that was typed.
  String? _sending;

  void _onCommentSent(BuildContext context, MomentCommentStates state) {
    final sent = _sending;
    if (sent == null) return;
    if (state.addCommentReqState == RequestState.loaded) {
      _sending = null;
      if (controller.text == sent) controller.clear();
    } else if (state.addCommentReqState == RequestState.error) {
      _sending = null;
      AppToast.error(context, state.addCommentMessage);
    }
  }

  late final TabController _controller;
  final ScrollController _scrollController = ScrollController();
  int currentIndex = 0;
  bool isTextEmpty = true;

  // Per-session set of moment ids whose view has already been recorded. Static
  // so re-opening the same moment within one app run never double-counts.
  static final Set<int> _recordedMomentIds = {};

  // Fires POST moment/{id}/view once per session. Fire-and-forget: never
  // awaited, failures are ignored so a lost view count can't affect the screen.
  void _recordMomentView(int momentId) {
    if (!_recordedMomentIds.add(momentId)) return;
    di<DioFactory>().post(MomentEndPoints.momentView(momentId.toString())).ignore();
  }

  @override
  void initState() {
    _controller =
        TabController(length: 2, animationDuration: Duration.zero, vsync: this);

    // listen to text input changes
    controller.addListener(() {
      setState(() {
        isTextEmpty = controller.text.trim().isEmpty;
      });
    });

    _controller.addListener(() {
      currentIndex = _controller.index;
      setState(() {}); // no need to update isTextEmpty here
    });

    MomentContentScreen.currentMomentId = widget.momentId.toString();
    di<MomentCommentBloc>()
        .add(AddListenerCommentEvent(momentId: widget.momentId.toString()));

    if (momentHasGifts) di<MomentGiftBloc>().add(GetMomentGifts(userId: widget.momentId));
    di<GetMomentLikesBloc>()
        .add(AddListenerLikeEvent(momentId: widget.momentId.toString()));
    // the screen loads its own comments and likes: a shared moment opens it with no feed tap before it
    di<MomentCommentBloc>().add(
        FetchMomentComment(momentId: widget.momentId.toString(), page: "1"));
    di<GetMomentLikesBloc>().add(
        GetMomentLikesEvent(momentId: widget.momentId.toString(), page: "1"));

    _recordMomentView(widget.momentId);

    super.initState();
  }

  @override
  void dispose() {
    _controller.dispose();
    _scrollController.dispose();
    MomentContentScreen.currentMomentId = "";
    di<MomentCommentBloc>()
        .add(RemoveListenerCommentEvent(momentId: widget.momentId.toString()));
    di<GetMomentLikesBloc>()
        .add(RemoveListenerLikeEvent(momentId: widget.momentId.toString()));
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    // deleting this moment (its author's menu) closes its page: the lists lose it and there is nothing left to show
    return BlocListener<MomentCommentBloc, MomentCommentStates>(
      bloc: di<MomentCommentBloc>(),
      listenWhen: (prev, curr) => prev.addCommentReqState != curr.addCommentReqState,
      listener: _onCommentSent,
      child: BlocListener<MomentBloc, MomentStates>(
      bloc: widget.momentBloc,
      listenWhen: (prev, curr) =>
          !prev.deleteMomentReqState.isLoaded &&
          curr.deleteMomentReqState.isLoaded,
      listener: (context, state) => Navigator.maybePop(context),
      child: _hostGifts(
      onSent: (message) {
        if (!ownsGiftSheet(context)) return;
        onMomentGiftSent(context, momentId: widget.momentId, message: message);
      },
      child: BlocBuilder<MomentBloc, MomentStates>(
        bloc: widget.momentBloc,
        buildWhen: (prev, curr) =>
            prev.reqState != curr.reqState ||
            prev.reqSearchState != curr.reqSearchState ||
            prev.myReqState != curr.myReqState ||
            prev.moments != curr.moments ||
            prev.searchMoments != curr.searchMoments ||
            prev.myMoments != curr.myMoments,
        builder: (context, state) {
          final shown = widget.type == MomentType.popular
              ? state.moments
              : widget.type == MomentType.search
                  ? state.searchMoments
                  : state.myMoments;
          if (widget.currentMomentIndex >= shown.length) {
            return const SizedBox.shrink();
          }
          return AppAsyncView(
            reqState: widget.type == MomentType.popular
                ? state.reqState
                : widget.type == MomentType.search
                    ? state.reqSearchState
                    : state.myReqState,
            title: MomentStrings.noMomentsFound.tr(),
            subTitle: MomentStrings.noMomentsFoundSubTitle.tr(),
            onTap: () {
              di<MomentCommentBloc>().add(FetchMomentComment(
                  momentId: widget.momentId.toString(), page: "1"));
              di<GetMomentLikesBloc>().add(GetMomentLikesEvent(
                  momentId: widget.momentId.toString(), page: "1"));
            },
            child: RefreshIndicator(
              onRefresh: () async {
                di<MomentCommentBloc>().add(FetchMomentComment(
                    momentId: widget.momentId.toString(), page: "1"));
                di<GetMomentLikesBloc>().add(GetMomentLikesEvent(
                    momentId: widget.momentId.toString(), page: "1"));
                if (momentHasGifts) {
                  di<MomentGiftBloc>()
                      .add(GetMomentGifts(userId: widget.momentId));
                }
              },
              child: AppScaffold(
                resizeToAvoidBottomInset: true,
                backgroundColor: ColorManager.scaffoldBg,
                appBar: AppBarWidget(
                  title: MomentStrings.statusDetails.tr(),
                  actions: [
                    PopupMenuButton<int>(
                      icon: Icon(
                        Icons.more_horiz,
                        size: 28.sp,
                        color: momentHeaderInk(),
                      ),
                      onSelected: (value) async {
                        if (value == 1) {
                          Navigator.push(
                              context,
                              MaterialPageRoute(
                                  builder: (context) => MomentReportDialog(
                                        momentId: widget.currentMoment.momentId
                                            .toString(),
                                      )));
                        } else if ((value == 2)) {
                          widget.momentBloc.add(
                            DeleteMomentData(
                              type: widget.type,
                              momentId:
                                  widget.currentMoment.momentId.toString(),
                              context: context,
                            ),
                          );
                        } else if ((value == 3)) {
                          try {
                            final Map<String, dynamic> map_ = {
                              'type': 'moment',
                              'id': widget.momentId,
                              'data':
                                  MomentModel.fromEntity(widget.currentMoment),
                              'path': 'moment',
                            };
                            final String dynamicLink = await DynamicLinkHandler
                                .instance
                                .buildShareLink(DynamicLinkHandler.encodePayload(map_));
                            await shareMoment(
                              source: widget.momentBloc.feedSource,
                              momentId: widget.momentId,
                              link: Uri.parse(dynamicLink),
                              subject: MomentStrings.amazingMoment.tr(),
                            );
                          } catch (error) {
                            AppToast.error(context, MomentStrings.unableToShareMoment.tr());
                          }
                        }
                      },
                      itemBuilder: (context) => [
                        if (!isMyMoment(widget.currentMoment, MyDataModel.getInstance().id))
                          PopupMenuItem(
                            value: 1,
                            child: Center(
                              child: Row(
                                mainAxisAlignment: MainAxisAlignment.center,
                                crossAxisAlignment: CrossAxisAlignment.center,
                                children: [
                                  Image.asset(
                                    MomentAssets.dangerIcon,
                                    height: 20.w,
                                    width: 20.w,
                                    color: AppRole.onDark,
                                  ),
                                  AppSpace.xs.wBox,
                                  TextWidget(
                                    MomentStrings.flag.tr(),
                                    textAlign: TextAlign.center,
                                    style: context.bodyMedium
                                        .colorExt(AppRole.onDark),
                                  ),
                                ],
                              ),
                            ),
                          ),
                        if (isMyMoment(widget.currentMoment, MyDataModel.getInstance().id))
                          PopupMenuItem(
                            value: 2,
                            child: Center(
                              child: Row(
                                mainAxisAlignment: MainAxisAlignment.center,
                                crossAxisAlignment: CrossAxisAlignment.center,
                                children: [
                                  Image.asset(
                                    MomentAssets.trashIcon,
                                    height: 20.w,
                                    width: 20.w,
                                    color: AppRole.onDark,
                                  ),
                                  AppSpace.xs.wBox,
                                  TextWidget(
                                    StringManager.delete.tr(),
                                    textAlign: TextAlign.center,
                                    style: context.bodyMedium
                                        .colorExt(AppRole.onDark),
                                  ),
                                ],
                              ),
                            ),
                          ),
                        PopupMenuItem(
                          value: 3,
                          child: Center(
                            child: Row(
                              mainAxisAlignment: MainAxisAlignment.center,
                              crossAxisAlignment: CrossAxisAlignment.center,
                              children: [
                                Image.asset(
                                  MomentAssets.shareMoment,
                                  height: 20.w,
                                  width: 20.w,
                                  color: AppRole.onDark,
                                ),
                                AppSpace.xs.wBox,
                                TextWidget(
                                  StringManager.share.tr(),
                                  textAlign: TextAlign.center,
                                  style: context.bodyMedium
                                      .colorExt(AppRole.onDark),
                                ),
                              ],
                            ),
                          ),
                        ),
                      ],
                      offset: const Offset(50, 30),
                      shape: RoundedRectangleBorder(
                        borderRadius: BorderRadius.circular(AppRadius.sm.r),
                      ),
                      color: AppRole.shadow(0.69),
                      elevation: 2,
                    ),
                  ],
                ),
                body: Stack(
                  children: [
                    SafeArea(
                      child: CustomScrollView(
                        controller: _scrollController,
                        slivers: [
                          SliverToBoxAdapter(
                            child: MomentContentItem(
                              type: widget.type,
                              momentBloc: widget.momentBloc,
                              moment: widget.type == MomentType.popular
                                  ? state.moments[widget.currentMomentIndex]
                                  : widget.type == MomentType.search
                                      ? state.searchMoments[
                                          widget.currentMomentIndex]
                                      : state.myMoments[
                                              widget.currentMomentIndex],
                              currentMomentIndex: widget.currentMomentIndex,
                            ),
                          ),
                          SliverToBoxAdapter(
                            child: AppSpace.xs.hBox,
                          ),
                          if (momentHasGifts)
                            const SliverToBoxAdapter(
                              child: GiftListView(),
                            ),
                          SliverToBoxAdapter(
                            child: AppSpace.xs.hBox,
                          ),
                          SliverToBoxAdapter(
                            child: MomentContentTabBar(
                              controller: _controller,
                              likesCount: (widget.type == MomentType.popular
                                      ? state.moments[widget.currentMomentIndex]
                                      : widget.type == MomentType.search
                                          ? state.searchMoments[
                                              widget.currentMomentIndex]
                                          : state.myMoments[
                                                  widget.currentMomentIndex])
                                  .likeNum,
                              commentsCount: (widget.type ==
                                          MomentType.popular
                                      ? state.moments[widget.currentMomentIndex]
                                      : widget.type == MomentType.search
                                          ? state.searchMoments[
                                              widget.currentMomentIndex]
                                          : state.myMoments[
                                                  widget.currentMomentIndex])
                                  .commentNum,
                            ),
                          ),
                          if (_controller.index == 0) ...[
                            MomentCommentsView(momentId: widget.momentId),
                            SliverToBoxAdapter(
                              child: (AppSpace.hero + AppSpace.lg).hBox,
                            ),
                          ],
                          if (_controller.index == 1)
                            MomentLikesView(momentId: widget.momentId),
                        ],
                      ),
                    ),
                    _controller.index == 0
                        ? Positioned(
                            bottom: 0,
                            left: 0,
                            child: Container(
                              height: 80.h,
                              width: ScreenUtil().screenWidth,
                              padding: EdgeInsets.all(AppSpace.lg.r),
                              decoration: BoxDecoration(
                                  color: ColorManager.surfaceCardColor,
                                  borderRadius: BorderRadius.only(
                                    topLeft: Radius.circular(AppRadius.sm.r),
                                    topRight: Radius.circular(AppRadius.sm.r),
                                  )),
                              child: Row(
                                crossAxisAlignment: CrossAxisAlignment.center,
                                children: [
                                  Expanded(
                                    child: AppTextField.styled(
                                      MomentStrings.pleaseComment.tr(),
                                      controller: controller,
                                      textColor: ColorManager.textPrimary,
                                      fillColor: ColorManager.surfaceCardColor,
                                      enabledBorder: InputBorder.none,
                                      focusedErrorBorder: InputBorder.none,
                                      errorBorder: InputBorder.none,
                                      focusedBorder: InputBorder.none,
                                    ),
                                  ),
                                  SizedBox(width: AppSpace.sm.w),
                                  Row(
                                    children: [
                                      if (!isTextEmpty)
                                        Container(
                                          padding: EdgeInsetsDirectional.symmetric(horizontal: AppSpace.md.w, vertical: AppSpace.md.h),
                                          decoration: BoxDecoration(
                                            color: ColorManager.primary,
                                            shape: BoxShape.circle,
                                          ),
                                          child: InkWell(
                                            onTap: () {
                                              if (controller.text.isNotEmpty) {
                                                if (!TypedTextCheck.allows(controller.text, field: 'comment')) return;
                                                _sending = controller.text;
                                                di<MomentCommentBloc>().add(
                                                    AddMomentComment(
                                                        type: widget.type,
                                                        momentBloc:
                                                            widget.momentBloc,
                                                        momentId: widget
                                                            .momentId
                                                            .toString(),
                                                        comment:
                                                            controller.text));
                                              }
                                            },
                                            child: ImageWidget(
                                              height: 18,
                                              width: 20,
                                              boxFit: BoxFit.fill,
                                              image: MomentAssets.sendIcon,
                                              color:
                                                  ColorManager.buttonTextColor,
                                            ),
                                          ),
                                        ),
                                      SizedBox(width: AppSpace.sm.w),
                                      if (isTextEmpty && Places.entries('gift.open').isNotEmpty)
                                        InkWell(
                                          key: const ValueKey('moment_content_gift'),
                                          onTap: () {
                                            claimGiftSheet(context, () => Places.call('gift.open', {
                                              'context': context,
                                              'target': {
                                                'userId': widget
                                                    .currentMoment.userId
                                                    .toString(),
                                                'userName': widget
                                                    .currentMoment.userName,
                                                'userImage': widget
                                                    .currentMoment.userImage,
                                              },
                                              'transport': MomentGiftTransport(
                                                placeId: widget.momentId
                                                    .toString(),
                                                ownerId: widget
                                                    .currentMoment.userId
                                                    .toString(),
                                              ).values,
                                            }));
                                          },
                                          child: ShowSVGA(
                                            svgaAssetPath:
                                                MomentAssets.giftButton,
                                            width: 35.w,
                                            height: 35.h,
                                          ),
                                        ),
                                    ],
                                  ),
                                ],
                              ),
                            ),
                          )
                        : const SizedBox(),
                  ],
                ),
              ),
            ),
          );
        },
      ),
    )));
  }
}

class MomentContentTabBar extends StatelessWidget {
  const MomentContentTabBar({
    super.key,
    required this.likesCount,
    required this.controller,
    required this.commentsCount,
  });

  final TabController controller;
  final int commentsCount;
  final int likesCount;

  @override
  Widget build(BuildContext context) {
    return AppTabBar(
      controller: controller,
      isScrollable: true,
      labels: [
        "${MomentStrings.comments.tr()} $commentsCount",
        "${MomentStrings.likes.tr()} $likesCount",
      ],
    );
  }
}

/// The gift feature's send feedback and animation layer around [child] (the `gift.host` place); without it [child] as it is.
Widget _hostGifts({required Widget child, required void Function(String message) onSent}) =>
    Places.entry('gift.host', 'gift') == null
        ? child
        : PlaceView('gift.host', id: 'gift', args: {'child': child, 'onSent': onSent});
