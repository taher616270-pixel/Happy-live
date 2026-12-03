import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/live/live_strings.dart';
import 'package:general/src/features/live/live_assets.dart';

import 'package:general/src/features/live/engine/live_message_boards.dart';
import 'package:general/src/components/utd_stream/live_session.dart' show LiveSessions;
import 'package:general/src/core/index.dart';
import 'package:general/src/features/live/engine/models/stream_model.dart';
import 'package:general/src/features/live/engine/live_engine_session.dart';
import 'package:general/src/features/live/presentation/live_gift_transport.dart';
import 'package:general/src/features/live/presentation/live_room_data.dart';
import 'package:general/src/features/live/presentation/profile/profile_frame_catalog.dart';
import 'package:general/src/features/live/presentation/profile/profile_frame_media.dart';
import 'package:general/src/features/live/presentation/profile/profile_frame_preview.dart';
import 'package:general/src/components/person_look/name_plate.dart';
import 'package:general/src/components/utd_stream/catalog_lookup.dart';
import 'package:general/src/core/entities/user_entity.dart';
import 'package:general/src/core/base/name_mark.dart';
import 'package:general/src/core/widgets/name_marks_row.dart';
import 'package:general/src/components/utd_stream/user_in_room_model.dart';
import 'package:general/src/features/live/presentation/profile/widgets/live_follow_button.dart';

import 'package:general/src/features/live/presentation/profile/bloc/extra_data_profile_bloc.dart';
import 'package:general/src/features/live/presentation/profile/widgets/live_profile_identity.dart';
import 'package:general/src/features/live/presentation/profile/live_old_profile_permission_menu.dart';
import 'package:general/src/features/live/presentation/profile/second_card_body.dart';

class LiveProfileBody extends StatefulWidget {
  final StreamModel roomData;
  final UserInRoomModel userData;
  final bool isMyProfile;
  final String userId;

  /// Non-null when the card previews a store/bag frame: that frame is applied
  /// instead of the one the user wears (app#203).
  final ProfileFramePreview? preview;

  const LiveProfileBody({
    super.key,
    required this.roomData,
    required this.userData,
    required this.isMyProfile,
    required this.userId,
    this.preview,
  });

  @override
  State<LiveProfileBody> createState() => _LiveProfileBodyState();
}

class _LiveProfileBodyState extends State<LiveProfileBody> {
  String vipImage = '';
  String vipType = '';
  String vipId = '';
  bool? halfImageProfile;
  ValueNotifier<Color?> backgroundColor =
      ValueNotifier<Color?>(AppRole.coverBlack);
  late final FetchExtraDataBloc _fetchExtraDataBloc;

  @override
  void initState() {
    super.initState();
    _resolveVipFrame();
    _fetchExtraDataBloc = di<FetchExtraDataBloc>();
    _fetchExtraDataBloc.add(FetchExtraDataProfile(userId: widget.userId));
  }

  void _resolveVipFrame() {
    final p = widget.preview;
    if (p != null) {
      vipImage = p.image;
      vipType = p.imageType;
      halfImageProfile = p.isHalf;
      vipId = p.id;
      return;
    }
    final id = (widget.userData.profileFrameId ?? '0').toString();
    final frame = ProfileFrameCatalog.find(id);
    if (frame != null) {
      _applyFrame(frame);
    } else if (id.isNotEmpty && id != '0') {
      // Worn but not in the cached list (a ware added since the last refresh).
      ProfileFrameCatalog.findOrRefresh(id).then((fresh) {
        if (fresh == null || !mounted) return;
        setState(() => _applyFrame(fresh));
      });
    }
  }

  void _applyFrame(CatalogItem frame) {
    vipImage = frame.image;
    halfImageProfile = frame.isHalf;
    vipType = frame.imageType;
    vipId = '${frame.id}';
  }

  /// A VAP frame that could not be played in any way: the card is drawn as one with no frame.
  bool _frameFailed = false;

  @override
  Widget build(BuildContext context) {
    final hasProfileFrame = !_frameFailed && (widget.preview != null ||
        (widget.userData.profileFrameId != null &&
        widget.userData.profileFrameId != "" &&
        widget.userData.profileFrameId != "0"));
    final screenWidth = ScreenUtil().screenWidth;
    bool isOnSeat = (LiveRoomData.instance.liveController?.seatController
                .getSeatIndexByUserId(widget.userData.id.toString()) ?? -1) >=
        0;
    backgroundColor.value = vipImage.isEmpty
        ? AppRole.surfaceSunken
        : halfImageProfile == true
            ? AppRole.surfaceSunken
            : hasProfileFrame
                ? ColorManager.transparent
                : AppRole.surfaceSunken;

    Widget buildProfileFrame({required bool ignorePointer}) {
      // No VIP frame for this user: render nothing. Rendering an empty-url image
      // here would fire detectError and flip backgroundColor to black, turning
      // the profile sheet's button black-on-black. Keep the light default.
      if (vipImage.isEmpty) return const SizedBox.shrink();
      final Widget frameWidget = profileFrameMedia(
        vipType: vipType,
        vipImage: vipImage,
        width: screenWidth,
        onError: () => backgroundColor.value = AppRole.coverBlack,
        onNoFrame: () {
          if (mounted) setState(() => _frameFailed = true);
        },
      );

      return Positioned(
        top: ignorePointer ? -150.h : -85.h,
        left: 0,
        right: 0,
        bottom: 0,
        child: ignorePointer ? IgnorePointer(child: frameWidget) : frameWidget,
      );
    }

    return Stack(
      clipBehavior: Clip.none,
      children: [
        if (hasProfileFrame && halfImageProfile == false)
          buildProfileFrame(ignorePointer: true),
        ValueListenableBuilder(
            valueListenable: backgroundColor,
            builder: (context, value, child) {
              return Container(
                decoration: BoxDecoration(
                  color: value,
                  borderRadius:
                      BorderRadius.vertical(top: Radius.circular(AppRadius.sm.r)),
                ),
                child: Padding(
                  padding: context.paddingOnly(
                    start: AppSpace.xs,
                    top: backgroundColor.value != AppRole.coverBlack
                        ? halfImageProfile == true
                            ? AppSpace.xxxl
                            : (hasProfileFrame && halfImageProfile == false)
                                ? AppSpace.hero
                                : AppSpace.xxxl
                        : AppSpace.xxxl,
                    end: AppSpace.xs,
                  ),
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      InkWell(
                        onTap: () {
                          final int? targetId = widget.userData.id;
                          if (targetId == null || targetId == 0) return;
                          context.popRoute();
                          Methods().userProfileNavigator(
                            context: context,
                            user_: const UserEntity(),
                            extras: const {'from_room': true},
                            userId: targetId.toString(),
                          );
                        },
                        child: UserImage(
                          image: widget.userData.image ?? '',
                          displayName: widget.userData.name ?? '',
                          imageSize: 80,
                          overlay: widget.userData.frame,
                          overlayType: widget.userData.frameType,
                          overlaySize: 125,
                        ),
                      ),
                      AppSpace.md.hBox,
                      GradientNameText(
                        width: 150.w,
                        shimmer: widget.userData.vipColorName != null &&
                            (widget.userData.vipColorName ?? '')
                                .startsWith('#'),
                        text: widget.userData.name ?? '',
                        color: Methods.safeHexColor(
                                widget.userData.vipColorName) ??
                            AppRole.textPrimary,
                        mainAxisAlignment: MainAxisAlignment.start,
                        textAlign: TextAlign.center,
                        textStyle: AppText.heading(context, color: 
                            Methods.safeHexColor(
                                    widget.userData.vipColorName) ??
                                AppRole.textPrimary),
                      ),
                      AppSpace.xs.hBox,
                      LiveProfileIdentity(
                        user: widget.userData,
                        bloc: _fetchExtraDataBloc,
                        onOpenProfile: LiveProfileIdentity.openProfile(context, widget.userData),
                      ),
                      if ((widget.userData.vipImage ?? '').isNotEmpty)
                        Padding(
                          padding: EdgeInsets.only(top: AppSpace.xs.h),
                          child: NamePlate(image: widget.userData.vipImage ?? '', height: 20.h, width: 38.w),
                        ),
                      // the badges the badges feature puts next to a name (nothing without it)
                      NameMarksRow(
                        user: NameMarkContext(data: const {}, userId: widget.userId),
                        spacing: 5.w,
                      ),
                      AppSpace.xs.hBox,
                      Padding(
                        padding: context.paddingSymmetric(horizontal: AppSpace.xl),
                        child: Column(
                          children: [
                            SecondCardLiveProfileBody(
                              userData: widget.userData,
                            ),
                            AppSpace.md.hBox,
                            Row(
                              mainAxisAlignment: MainAxisAlignment.center,
                              children: [
                                if (widget.userData.id !=
                                    MyDataModel.getInstance().id)
                                  BlocBuilder<FetchExtraDataBloc,
                                      FetchExtraDataStates>(
                                    bloc: _fetchExtraDataBloc,
                                    builder: (context, state) {
                                      if (state.extraProfileData != null) {
                                        return LiveFollowButton(
                                          userData: widget.userData,
                                          initialIsFollow: state
                                                  .extraProfileData?.isFollow ??
                                              false,
                                        );
                                      } else if (state.requestState.isError ||
                                          state.requestState ==
                                              RequestState.offline) {
                                        return const SizedBox();
                                      } else {
                                        return SizedBox(
                                          width: 100.w,
                                          height: 35.h,
                                          child: AppLoading(color: AppRole.coverBlack, size: 20),
                                        );
                                      }
                                    },
                                  ),
                                if (widget.userData.id !=
                                    MyDataModel.getInstance().id)
                                  AppSpace.md.wBox,
                                // Mention "@" — quick, always-visible action next
                                // to send-gift (for other users in an audio room),
                                // instead of being buried in the 3-dots menu.
                                if (widget.userData.id !=
                                        MyDataModel.getInstance().id &&
                                    LiveSessions.current.isActive) ...[
                                  AppButton.styled(
                                    onPressed: () {
                                      final name = widget.userData.name
                                              ?.replaceAll(" ", "_") ??
                                          "";
                                      final nav = Navigator.of(context);
                                      nav.pop();
                                      final board = LiveMessageBoards.route(
                                          mention: "@$name");
                                      if (board != null) nav.push(board);
                                    },
                                    width: 44.w,
                                    backgroundColor:
                                        AppRole.surface,
                                    paddingButton: context.paddingAll(AppSpace.sm),
                                    height: 35.h,
                                    title: TextWidget(
                                      "@",
                                      style: context.bodyLarge.bold
                                          .colorExt(ColorManager.inkOn(AppRole.surface)),
                                    ),
                                  ),
                                  AppSpace.sm.wBox,
                                ],
                                AppButton.styled(
                                  onPressed: () {
                                    Navigator.pop(context);
                                    Places.call('gift.open', {
'context': context,
'target': {
'userId': widget.userData.id.toString(),
'userName': widget.userData.name ?? '',
'userImage': widget.userData.image ?? '',
},
'transport': LiveGiftTransport(
placeId: widget.roomData.streamId.toString(),
ownerId: widget.roomData.ownerId.toString(),
).values,
});
                                  },
                                  width: 100.w,
                                  // Card color from the admin-panel theme (was a
                                  // hardcoded purple).
                                  backgroundColor: AppRole.surface,
                                  paddingButton: context.paddingAll(AppSpace.sm),
                                  height: 35.h,
                                  title: Row(
                                    children: [
                                      Image.asset(
                                        LiveAssets.sendGiftIcon,
                                        height: 25.h,
                                      ),
                                      AppSpace.md.wBox,
                                      TextWidget(
                                        LiveStrings.sendGift.tr(),
                                        style: context.bodyMedium.bold
                                            .colorExt(ColorManager.inkOn(AppRole.surface)),
                                      ),
                                    ],
                                  ),
                                ),
                                (((widget.roomData.ownerId ==
                                                    MyDataModel.getInstance()
                                                        .id &&
                                                widget.userData.id !=
                                                    MyDataModel.getInstance()
                                                        .id) ||
                                            (widget.userData.id ==
                                                MyDataModel.getInstance().id) ||
                                            ((LiveEngineSession.instance.adminsInRoom
                                                        .containsKey(
                                                      MyDataModel.getInstance()
                                                          .id
                                                          .toString(),
                                                    ) &&
                                                    (LiveEngineSession.instance.adminsInRoom
                                                            .containsKey(
                                                          widget.userData.id
                                                              .toString(),
                                                        )) ==
                                                        false) &&
                                                widget.userData.id !=
                                                    widget.roomData.ownerId)) &&
                                        isOnSeat)
                                    ? Row(
                                        children: [
                                          AppSpace.md.wBox,
                                          AppButton.styled(
                                            onPressed: () async {
                                              if (widget.userData.id ==
                                                  MyDataModel.getInstance()
                                                      .id) {
                                                final controller = LiveRoomData.instance.liveController;
                                                if (controller != null) {
                                                  // Best-effort leave; leaveSeat
                                                  // returns false on rejection
                                                  // (no longer throws).
                                                  await controller.seatController.leaveSeat(
                                                    MyDataModel.getInstance().id.toString(),
                                                  );
                                                }
                                                Navigator.pop(context);
                                              } else {
                                                try {
                                                  final controller = LiveRoomData.instance.liveController;
                                                  // kickFromSeat returns false when the engine
                                                  // rejects it (401 dead bearer / 403 not a
                                                  // moderator). Discarding it closed the sheet on
                                                  // a target still sitting on the seat.
                                                  var removed = true;
                                                  if (controller != null) {
                                                    final userId = widget.userData.id.toString();
                                                    final seatIndex = controller.seatController.getSeatIndexByUserId(userId);
                                                    if (seatIndex >= 0) {
                                                      removed = await controller.seatController.kickFromSeat(seatIndex, identity: MyDataModel.getInstance().id.toString());
                                                    }
                                                  }
                                                  if (!removed) {
                                                    if (context.mounted) {
                                                      AppToast.error(context, StringManager.someThingWentWrong.tr());
                                                    }
                                                    return;
                                                  }
                                                  if (context.mounted) context.popRoute();
                                                } catch (e) {
                                                  if (context.mounted) {
                                                    AppToast.error(context, e.toString());
                                                  }
                                                }
                                              }
                                            },
                                            width: 100.w,
                                            height: 35.h,
                                            borderColor: AppRole.textSecondary
                                                .withValues(alpha: 0.4),
                                            paddingButton:
                                                context.paddingAll(AppSpace.sm),
                                            // Card color, like every other
                                            // button in this row. It used to be
                                            // AppRole.coverBlack — the same
                                            // constant the label below used, so
                                            // the button rendered as a solid
                                            // black pill with the text invisible
                                            // inside it.
                                            backgroundColor:
                                                AppRole.surface,
                                            title: Row(
                                              children: [
                                                Image.asset(
                                                  LiveAssets.downArrow,
                                                  height: 25.h,
                                                ),
                                                AppSpace.md.wBox,
                                                TextWidget(
                                                  LiveStrings.leaveSeat
                                                      .tr(),
                                                  style: context
                                                      .bodyMedium.bold
                                                      .colorExt(ColorManager
                                                          .inkOn(AppRole.surface)),
                                                ),
                                              ],
                                            ),
                                          )
                                        ],
                                      )
                                    : const SizedBox(),
                              ],
                            ),
                            AppSpace.md.hBox,
                          ],
                        ),
                      ),
                    ],
                  ),
                ),
              );
            }),
        if (MyDataModel.getInstance().id != widget.userData.id)
          Positioned(
            right: 15,
            top: (hasProfileFrame && halfImageProfile == false) ? 105.h : 15.h,
            child: LiveOldProfilePermissionMenu(
              roomData: widget.roomData,
              halfImageProfile: halfImageProfile,
              userData: widget.userData,
            ),
          ),
        if (hasProfileFrame && halfImageProfile == true)
          buildProfileFrame(ignorePointer: false),
      ],
    );
  }
}
