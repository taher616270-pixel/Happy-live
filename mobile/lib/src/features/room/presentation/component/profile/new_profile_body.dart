import 'package:general/src/features/room/engine/agora_config.dart';
import 'package:general/src/features/room/engine/agora_room_controller.dart';
import 'package:general/src/core/base/place_actions.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/room/room_strings.dart';
import 'package:general/src/features/room/room_assets.dart';
import 'package:general/src/features/room/engine/room_message_boards.dart';
import 'package:general/src/features/room/presentation/component/profile/profile_frame_media.dart';
import 'package:general/src/features/room/presentation/gifts/transport/room_gift_transport.dart';
import 'package:general/src/features/room/presentation/component/profile/profile_frame_catalog.dart';
import 'package:general/src/features/room/presentation/component/profile/profile_frame_preview.dart';
import 'package:general/src/components/utd_stream/catalog_lookup.dart';
import 'package:general/src/core/entities/user_entity.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/components/utd_stream/user_in_room_model.dart';
import 'package:general/src/features/room/presentation/component/profile/component/new_profile_permission_menu.dart';
import 'package:general/src/features/room/presentation/component/profile/widgets/new_follow_button.dart';

import '../../../room.dart';
import 'bloc/extra_data_profile_bloc.dart';
import 'widgets/room_profile_identity.dart';

class NewProfileBody extends StatefulWidget {
  final EnterRoomModel roomData;
  final UserInRoomModel userData;
  final bool isMyProfile;
  final String userId;

  /// Non-null when the card previews a store/bag frame: that frame is applied
  /// instead of the one the user wears.
  final ProfileFramePreview? preview;

  const NewProfileBody({
    super.key,
    required this.roomData,
    required this.userData,
    required this.isMyProfile,
    required this.userId,
    this.preview,
  });

  @override
  State<NewProfileBody> createState() => _NewProfileBodyState();
}

class _NewProfileBodyState extends State<NewProfileBody> {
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
      // No VIP frame: render nothing. An empty-url image here would fire
      // detectError and flip backgroundColor to black (black-on-black button).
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

      if (!ignorePointer) {
        return frameWidget;
      }
      return profileFrameBox(
        frame: frameWidget,
        top: 70.h,
        referenceHeight: MediaQuery.sizeOf(context).height * 0.75 + 70.h,
      );
    }

    return ConstrainedBox(
      constraints: BoxConstraints(
        maxHeight: MediaQuery.sizeOf(context).height * 0.75,
        minHeight: 300.h,
      ),
      child: Stack(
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
                  // as tall as its content (up to the cap), scrolling only when the content is taller
                  child: CustomScrollView(
                    shrinkWrap: true,
                    slivers: [
                      SliverPadding(
                    padding: context.paddingOnly(
                      start: 0,
                      top: backgroundColor.value != ColorManager.black
                          ? halfImageProfile == true
                              ? 35
                              : (hasProfileFrame && halfImageProfile == false)
                                  ? 80
                                  : 35
                          : 35,
                      end: 0,
                    ),
                    sliver: SliverToBoxAdapter(child: Column(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        AppSpace.md.hBox,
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
                        Padding(
                          padding: context.paddingSymmetric(
                            horizontal: 20.w,
                            vertical: 10.h,
                          ),
                          child: Column(
                            children: [
                              Row(
                                mainAxisAlignment:
                                    MainAxisAlignment.spaceEvenly,
                                children: [
                                  Column(
                                    children: [
                                      TextWidget(
                                        AppNum.adaptive(
                                          int.tryParse(
                                            widget.userData.receiverExp
                                                    ?.toString() ??
                                                '0',
                                          ) ?? 0,
                                        ),
                                        style: context.bodyMedium.bold
                                            .colorExt(ColorManager.black),
                                      ),
                                      AppSpace.xs.hBox,
                                      TextWidget(
                                        RoomStrings.received.tr(),
                                        style: context.bodySmall
                                            .colorExt(ColorManager.black),
                                      ),
                                    ],
                                  ),
                                  // a build without the social feature has no followers to count
                                  if (PlaceActions.available('social.relations'))
                                  Column(
                                    children: [
                                      TextWidget(
                                        widget.userData.numberOfFriends
                                                ?.toString() ??
                                            '0',
                                        style: context.bodyMedium.bold
                                            .colorExt(ColorManager.black),
                                      ),
                                      AppSpace.xs.hBox,
                                      TextWidget(
                                        RoomStrings.followers.tr(),
                                        style: context.bodySmall
                                            .colorExt(ColorManager.black),
                                      ),
                                    ],
                                  ),
                                  // a build without the social feature has no followers to count
                                  if (PlaceActions.available('social.relations'))
                                  Column(
                                    children: [
                                      TextWidget(
                                        widget.userData.numberOfFollowings
                                                ?.toString() ??
                                            '0',
                                        style: context.bodyMedium.bold
                                            .colorExt(ColorManager.black),
                                      ),
                                      AppSpace.xs.hBox,
                                      TextWidget(
                                        RoomStrings.followings.tr(),
                                        style: context.bodySmall
                                            .colorExt(ColorManager.black),
                                      ),
                                    ],
                                  ),
                                ],
                              ),
                              AppSpace.md.hBox,
                              if (widget.userData.myAgency != null &&
                                  widget.userData.myAgency?['id'] != null &&
                                  widget.userData.myAgency?['id'] != 0)
                                Container(
                                  decoration: BoxDecoration(
                                    image: DecorationImage(
                                      image: AssetImage(
                                        RoomAssets.agencyRoomProfileBG,
                                      ),
                                      fit: BoxFit.fill,
                                    ),
                                  ),
                                  child: Padding(
                                    padding: const EdgeInsets.all(AppSpace.sm),
                                    child: Row(
                                      children: [
                                        CacheImageWidget(
                                          url: EndPoints.getImage(
                                              widget.userData.myAgency?['image'] ??
                                                  ''),
                                          displayName:
                                              widget.userData.myAgency?['name'] ??
                                                  '',
                                          height: 60.h,
                                          width: 60.w,
                                          radius: 8.r,
                                          boxFit: BoxFit.cover,
                                        ),
                                        AppSpace.md.wBox,
                                        Column(
                                          crossAxisAlignment:
                                              CrossAxisAlignment.start,
                                          children: [
                                            TextWidget(
                                              widget.userData.myAgency?['name'] ??
                                                  '',
                                              style: context.bodyMedium.bold
                                                  .colorExt(Colors.brown),
                                            ),
                                            AppSpace.xs.hBox,
                                            PublicIdView(value: widget
                                                      .userData.myAgency?['id']
                                                      .toString() ??
                                                  '', copyable: false != false, textStyle: context.bodyMedium.w300
                                                  .colorExt(Colors.brown)
                                                  .copyWith(
                                                      height: 0.1,
                                                      fontSize: AppText.minSize.sp), plainColor: Colors.brown, mainAxisAlignment: MainAxisAlignment.start),
                                          ],
                                        ),
                                      ],
                                    ),
                                  ),
                                ),
                              AppSpace.md.hBox,
                              Row(
                                mainAxisAlignment:
                                    MainAxisAlignment.spaceAround,
                                children: [
                                  if (widget.userData.id !=
                                      MyDataModel.getInstance().id)
                                    BlocBuilder<FetchExtraDataBloc,
                                        FetchExtraDataStates>(
                                      bloc: _fetchExtraDataBloc,
                                      builder: (context, state) {
                                        if (state.extraProfileData != null) {
                                          return NewFollowButton(
                                            userData: widget.userData,
                                            initialIsFollow: state
                                                    .extraProfileData
                                                    ?.isFollow ??
                                                false,
                                          );
                                        } else if (state.requestState.isError || state.requestState == RequestState.offline) {
                                          return const SizedBox();
                                        } else {
                                          return SizedBox(
                                            width: 100.w,
                                            height: 35.h,
                                            child: const Center(
                                              child: SizedBox(
                                                width: 20,
                                                height: 20,
                                                child:
                                                    AppLoading(color: ColorManager.black),
                                              ),
                                            ),
                                          );
                                        }
                                      },
                                    ),
                                  if (widget.userData.id !=
                                      MyDataModel.getInstance().id)
                                    ProfileButtomWidget(
                                      context: context,
                                      title: RoomStrings.gift.tr(),
                                      onTap: () {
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
                                      image: RoomAssets.roomProfileSendGift,
                                    ),
                                  if (widget.userData.id ==
                                      MyDataModel.getInstance().id)
                                    ProfileButtomWidget(
                                      context: context,
                                      title: RoomStrings.profile.tr(),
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
                                      image: RoomAssets.homeNew,
                                    ),
                                  if (widget.userData.id !=
                                      MyDataModel.getInstance().id)
                                    ProfileButtomWidget(
                                      context: context,
                                      title: RoomStrings.taAtLabel.tr(),
                                      onTap: () {
                                        String name = widget.userData.name
                                                ?.replaceAll(" ", "_") ??
                                            "";
                                        final nav = Navigator.of(context);
                                        nav.pop();
                                        final board = RoomMessageBoards.route(
                                            mention: "@$name");
                                        if (board != null) nav.push(board);
                                      },
                                      image: RoomAssets.mentionNew,
                                    ),
                                  if (Places.entries('chats.open').isNotEmpty &&
                                      widget.userData.id !=
                                          MyDataModel.getInstance().id)
                                    ProfileButtomWidget(
                                      context: context,
                                      title: RoomStrings.message.tr(),
                                      onTap: () {
                                        Navigator.pop(context);
                                        Places.entry('chats.open', 'chats')
    ?.get<Future<void> Function(BuildContext, Map<String, Object?>)>('openConversation')
    ?.call(
                                          context,
                                          <String, Object?>{
                                            'hasColorName': false,
                                            'extras': const {'not_friend': true},
                                            'name': widget.userData.name ?? '',
                                            'image': widget.userData.image ?? '',
                                            'userId':
                                                '${widget.userData.id ?? 0}'},
                                        );
                                      },
                                      image: RoomAssets.messageNew,
                                    ),
                                  if (((widget.roomData.ownerId ==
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
                                                  (RoomData
                                                          .instance.adminsInRoom
                                                          .containsKey(
                                                        widget.userData.id
                                                            .toString(),
                                                      )) ==
                                                      false) &&
                                              widget.userData.id !=
                                                  widget.roomData.ownerId)) &&
                                      isOnSeat)
                                    Row(
                                      children: [
                                        AppSpace.md.wBox,
                                        ProfileButtomWidget(
                                          context: context,
                                          title:
                                              RoomStrings.leaveSeat.tr(),
                                          onTap: () async {
                                            if (widget.userData.id ==
                                                MyDataModel.getInstance()
                                                    .id) {
                                              final controller = RoomData.instance.utdController;
                                              if (AgoraConfig.isConfigured &&
                                                  AgoraRoomController.instance.isActive) {
                                                await AgoraRoomController.instance.leaveSeat();
                                              } else if (controller != null) {
                                                // Leaving is best-effort here;
                                                // leaveSeat returns false on
                                                // rejection (no longer throws).
                                                await controller.seatController.leaveSeat(
                                                  MyDataModel.getInstance().id.toString(),
                                                );
                                              }
                                              // The await gap can outlive the
                                              // sheet (Crashlytics: null check
                                              // on dead context, 1.0.29).
                                              if (context.mounted) {
                                                Navigator.pop(context);
                                              }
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
                                          image: RoomAssets.downArrowNew,
                                          size: 20,
                                        )
                                      ],
                                    ),
                                ],
                              ),
                            ],
                          ),
                        ),
                      ],
                    )),
                      ),
                    ],
                  ),
                );
              }),
          if (MyDataModel.getInstance().id != widget.userData.id)
            Positioned(
              right: 30.w,
              top:
                  (hasProfileFrame && halfImageProfile == false) ? 70.h : 15.h,
              child: NewProfilePermissionMenu(
                roomData: widget.roomData,
                halfImageProfile: halfImageProfile,
                userData: widget.userData,
              ),
            ),
          if (hasProfileFrame && halfImageProfile == true)
            Positioned(
              top: -100.h,
              child: SizedBox(
                  height: 400.h,
                  child:
                      Center(child: buildProfileFrame(ignorePointer: false))),
            ),
        ],
      ),
    );
  }
}

Widget ProfileButtomWidget(
    {required BuildContext context,
    required String title,
    int? size,
    required VoidCallback onTap,
    required String image}) {
  return GestureDetector(
    onTap: onTap,
    child: Column(
      children: [
        Image.asset(
          image,
          height: size?.h ?? 30.h,
          width: size?.w ?? 30.w,
          fit: BoxFit.cover,
        ),
        AppSpace.xs.hBox,
        Text(
          title,
          style: context.bodySmall.colorExt(ColorManager.black),
        ),
      ],
    ),
  );
}
