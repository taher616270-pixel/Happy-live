import 'package:general/src/features/room/engine/agora_config.dart';
import 'package:general/src/features/room/engine/agora_room_controller.dart';
import 'package:general/src/features/room/room_state_manager.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/room/room_strings.dart';
import 'package:general/src/features/room/room_assets.dart';
import 'package:general/src/features/room/engine/room_message_boards.dart';
import 'package:general/src/components/utd_stream/live_session.dart';
import 'package:general/src/features/room/presentation/gifts/transport/room_gift_transport.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/presentation/component/profile/profile_frame_catalog.dart';
import 'package:general/src/features/room/presentation/component/profile/profile_frame_media.dart';
import 'package:general/src/features/room/presentation/component/profile/profile_frame_preview.dart';
import 'package:general/src/components/utd_stream/catalog_lookup.dart';
import 'package:general/src/core/entities/user_entity.dart';
import 'package:general/src/components/utd_stream/user_in_room_model.dart';
import 'package:general/src/features/room/presentation/component/profile/widgets/follow_button.dart';

import '../../../room.dart';
import 'bloc/extra_data_profile_bloc.dart';
import 'component/profile_permission_menu.dart';
import 'component/second_card_body.dart';
import 'widgets/room_profile_identity.dart';

class ProfileBody extends StatefulWidget {
  final EnterRoomModel roomData;
  final UserInRoomModel userData;
  final bool isMyProfile;
  final String userId;

  /// Non-null when the card previews a store/bag frame: that frame is applied
  /// instead of the one the user wears.
  final ProfileFramePreview? preview;

  const ProfileBody({
    super.key,
    required this.roomData,
    required this.userData,
    required this.isMyProfile,
    required this.userId,
    this.preview,
  });

  @override
  State<ProfileBody> createState() => _ProfileBodyState();
}

class _ProfileBodyState extends State<ProfileBody> {
  String vipImage = '';
  String vipType = '';
  String vipId = '';
  bool? halfImageProfile;
  ValueNotifier<Color?> backgroundColor =
      ValueNotifier<Color?>(ColorManager.black);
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
    bool isOnSeat = (AgoraConfig.isConfigured &&
                AgoraRoomController.instance.isActive)
            ? AgoraRoomController.instance
                .isUserOnSeat(widget.userData.id.toString())
            : (RoomData.instance.utdController?.seatController
                    .isUserOnSeat(widget.userData.id.toString()) ??
                false);
    backgroundColor.value = vipImage.isEmpty
        ? ColorManager.whiteGrey
        : halfImageProfile == true
            ? ColorManager.whiteGrey
            : hasProfileFrame
                ? ColorManager.transparent
                : ColorManager.whiteGrey;

    Widget buildProfileFrame({required bool ignorePointer}) {
      // No VIP frame for this user: render nothing. Rendering an empty-url image
      // here would fire detectError and flip backgroundColor to black, turning
      // the profile sheet's button black-on-black. Keep the light default.
      if (vipImage.isEmpty) return const SizedBox.shrink();
      final Widget frameWidget = profileFrameMedia(
        vipType: vipType,
        vipImage: vipImage,
        width: screenWidth,
        onError: () => backgroundColor.value = ColorManager.black,
        onNoFrame: () {
          if (mounted) setState(() => _frameFailed = true);
        },
      );

      if (ignorePointer) {
        return profileFrameBox(
          frame: frameWidget,
          top: 150.h,
          referenceHeight: MediaQuery.sizeOf(context).height * 0.75 + 150.h,
        );
      }
      return Positioned(
        top: -85.h,
        left: 0,
        right: 0,
        bottom: 0,
        child: frameWidget,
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
                    start: 0,
                    top: backgroundColor.value != ColorManager.black
                        ? halfImageProfile == true
                            ? 35
                            : (hasProfileFrame && halfImageProfile == false)
                                ? 90
                                : 35
                        : 35,
                    end: 0,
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
                            ColorManager.blackColor,
                        mainAxisAlignment: MainAxisAlignment.start,
                        textAlign: TextAlign.center,
                        textStyle: context.bodyMedium.w500.size(18).colorExt(
                            Methods.safeHexColor(
                                    widget.userData.vipColorName) ??
                                ColorManager.blackColor),
                      ),
                      AppSpace.xs.hBox,
                      RoomProfileIdentity(
                        user: widget.userData,
                        bloc: _fetchExtraDataBloc,
                        onOpenProfile: RoomProfileIdentity.openProfile(context, widget.userData),
                      ),
                      AppSpace.xs.hBox,
                      Padding(
                        padding: context.paddingSymmetric(horizontal: 20),
                        child: Column(
                          children: [
                            SecondCardRoomProfileBody(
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
                                        return FollowButton(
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
                                          child: const Center(
                                            child: SizedBox(
                                              width: 20,
                                              height: 20,
                                              child: AppLoading(color: ColorManager.black),
                                            ),
                                          ),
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
                                    (di<RoomStateManager>().isInAudioRoom ||
                                        LiveSessions.current.isActive)) ...[
                                  AppButton.styled(
                                    onPressed: () {
                                      final name = widget.userData.name
                                              ?.replaceAll(" ", "_") ??
                                          "";
                                      final nav = Navigator.of(context);
                                      nav.pop();
                                      final board = RoomMessageBoards.route(
                                          mention: "@$name");
                                      if (board != null) nav.push(board);
                                    },
                                    width: 44.w,
                                    backgroundColor:
                                        PinnedColors.card,
                                    paddingButton: context.paddingAll(8),
                                    height: 35.h,
                                    title: TextWidget(
                                      "@",
                                      style: context.bodyLarge.bold
                                          .colorExt(ColorManager.inkOn(PinnedColors.card)),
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
'transport': RoomGiftTransport(
placeId: widget.roomData.id.toString(),
ownerId: widget.roomData.ownerId.toString(),
).values,
});
                                  },
                                  width: 100.w,
                                  // Card color from the admin-panel theme (was a
                                  // hardcoded purple).
                                  backgroundColor: PinnedColors.card,
                                  paddingButton: context.paddingAll(8),
                                  height: 35.h,
                                  title: Row(
                                    children: [
                                      Image.asset(
                                        RoomAssets.sendGiftRoom,
                                        height: 25.h,
                                      ),
                                      AppSpace.md.wBox,
                                      TextWidget(
                                        RoomStrings.sendGift.tr(),
                                        style: context.bodyMedium.bold
                                            .colorExt(ColorManager.inkOn(PinnedColors.card)),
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
                                            ((RoomData.instance.adminsInRoom
                                                        .containsKey(
                                                      MyDataModel.getInstance()
                                                          .id
                                                          .toString(),
                                                    ) &&
                                                    (RoomData.instance
                                                            .adminsInRoom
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
                                                final controller = RoomData.instance.utdController;
                                                if (AgoraConfig.isConfigured &&
                                                    AgoraRoomController.instance.isActive) {
                                                  await AgoraRoomController.instance.leaveSeat();
                                                } else if (controller != null) {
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
                                                  final controller = RoomData.instance.utdController;
                                                  // kickFromSeat returns false when the engine
                                                  // rejects it (401 dead bearer / 403 not a
                                                  // moderator). Discarding it closed the sheet on
                                                  // a target still sitting on the seat.
                                                  var removed = true;
                                                  if (AgoraConfig.isConfigured &&
                                                      AgoraRoomController.instance.isActive) {
                                                    removed = await AgoraRoomController.instance
                                                        .removeFromMic(widget.userData.id.toString());
                                                  } else if (controller != null) {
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
                                                  kickUserfromMic(
                                                    userId: widget.userData.id.toString(),
                                                  );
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
                                            borderColor: ColorManager.grey
                                                .withValues(alpha: 0.4),
                                            paddingButton:
                                                context.paddingAll(9),
                                            // Card color, like every other
                                            // button in this row. It used to be
                                            // ColorManager.black — the same
                                            // constant the label below used, so
                                            // the button rendered as a solid
                                            // black pill with the text invisible
                                            // inside it.
                                            backgroundColor:
                                                PinnedColors.card,
                                            title: Row(
                                              children: [
                                                Image.asset(
                                                  RoomAssets.downArrow,
                                                  height: 25.h,
                                                ),
                                                AppSpace.md.wBox,
                                                TextWidget(
                                                  RoomStrings.leaveSeat
                                                      .tr(),
                                                  style: context
                                                      .bodyMedium.bold
                                                      .colorExt(ColorManager
                                                          .inkOn(PinnedColors.card)),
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
            top: (hasProfileFrame && halfImageProfile == false) ? 75.h : 15.h,
            child: ProfilePermissionMenu(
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
