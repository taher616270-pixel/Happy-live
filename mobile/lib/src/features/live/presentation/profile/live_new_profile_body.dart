import 'package:flutter/foundation.dart' show visibleForTesting;
import 'package:general/src/core/base/place_actions.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/live/live_colors.dart';
import 'package:general/src/features/live/live_strings.dart';
import 'package:general/src/features/live/live_assets.dart';

import 'package:general/src/features/live/engine/live_message_boards.dart';
import 'package:general/src/features/live/presentation/profile/profile_frame_media.dart';
import 'package:general/src/features/live/presentation/profile/profile_frame_catalog.dart';
import 'package:general/src/features/live/presentation/profile/profile_frame_preview.dart';
import 'package:general/src/core/widgets/public_id/public_id_view.dart';
import 'package:general/src/components/person_look/name_plate.dart';
import 'package:general/src/components/utd_stream/catalog_lookup.dart';
import 'package:general/src/core/entities/user_entity.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/live/engine/models/stream_model.dart';
import 'package:general/src/features/live/engine/live_engine_session.dart';
import 'package:general/src/features/live/presentation/live_gift_transport.dart';
import 'package:general/src/features/live/presentation/live_room_data.dart';
import 'package:general/src/core/base/name_mark.dart';
import 'package:general/src/core/widgets/name_marks_row.dart';
import 'package:general/src/components/utd_stream/user_in_room_model.dart';
import 'package:general/src/features/live/presentation/profile/live_profile_permission_menu.dart';
import 'package:general/src/features/live/presentation/profile/widgets/live_new_follow_button.dart';

import 'package:general/src/features/live/presentation/profile/bloc/extra_data_profile_bloc.dart';
import 'package:general/src/features/live/presentation/profile/widgets/live_profile_identity.dart';

class LiveNewProfileBody extends StatefulWidget {
  final StreamModel roomData;
  final UserInRoomModel userData;
  final bool isMyProfile;
  final String userId;

  /// Non-null when the card previews a store/bag frame: that frame is applied
  /// instead of the one the user wears (app#203).
  final ProfileFramePreview? preview;

  const LiveNewProfileBody({
    super.key,
    required this.roomData,
    required this.userData,
    required this.isMyProfile,
    required this.userId,
    this.preview,
  });

  @override
  State<LiveNewProfileBody> createState() => _LiveNewProfileBodyState();
}

class _LiveNewProfileBodyState extends State<LiveNewProfileBody> {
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
      // No VIP frame: render nothing. An empty-url image here would fire
      // detectError and flip backgroundColor to black (black-on-black button).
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

      if (!ignorePointer) {
        return frameWidget;
      }
      return Positioned(
        top: -70.h,
        left: 0,
        right: 0,
        bottom: 0,
        child: IgnorePointer(child: frameWidget),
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
                  child: SingleChildScrollView(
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
                        50.verticalSpace,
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
                        Padding(
                          padding: context.paddingSymmetric(
                            horizontal: AppSpace.xl,
                            vertical: AppSpace.md,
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
                                        liveReceivedExpText(widget.userData.receiverExp),
                                        style: context.bodyMedium.bold
                                            .colorExt(AppRole.coverBlack),
                                      ),
                                      AppSpace.xs.hBox,
                                      TextWidget(
                                        LiveStrings.received.tr(),
                                        style: context.bodySmall
                                            .colorExt(AppRole.coverBlack),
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
                                            .colorExt(AppRole.coverBlack),
                                      ),
                                      AppSpace.xs.hBox,
                                      TextWidget(
                                        LiveStrings.followers.tr(),
                                        style: context.bodySmall
                                            .colorExt(AppRole.coverBlack),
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
                                            .colorExt(AppRole.coverBlack),
                                      ),
                                      AppSpace.xs.hBox,
                                      TextWidget(
                                        LiveStrings.followings.tr(),
                                        style: context.bodySmall
                                            .colorExt(AppRole.coverBlack),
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
                                        LiveAssets.profileGuildBackground,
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
                                                  .colorExt(LiveColors.profileIdText),
                                            ),
                                            AppSpace.xs.hBox,
                                            PublicIdView(value: widget
                                                      .userData.myAgency?['id']
                                                      .toString() ??
                                                  '', copyable: false != false, textStyle: context.bodyMedium.w300
                                                  .colorExt(LiveColors.profileIdText)
                                                  .copyWith(
                                                      height: 0.1,
                                                      fontSize: AppText.minSize), plainColor: LiveColors.profileIdText, mainAxisAlignment: MainAxisAlignment.start),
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
                                          return LiveNewFollowButton(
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
                                            child: AppLoading(color: AppRole.coverBlack, size: 20),
                                          );
                                        }
                                      },
                                    ),
                                  if (widget.userData.id !=
                                      MyDataModel.getInstance().id)
                                    ProfileButtomWidget(
                                      context: context,
                                      title: LiveStrings.gift.tr(),
                                      onTap: () {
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
                                      image: LiveAssets.profileSendGift,
                                    ),
                                  if (widget.userData.id ==
                                      MyDataModel.getInstance().id)
                                    ProfileButtomWidget(
                                      context: context,
                                      title: LiveStrings.profile.tr(),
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
                                      image: LiveAssets.homeNew,
                                    ),
                                  if (widget.userData.id !=
                                      MyDataModel.getInstance().id)
                                    ProfileButtomWidget(
                                      context: context,
                                      title: LiveStrings.taAtLabel.tr(),
                                      onTap: () {
                                        String name = widget.userData.name
                                                ?.replaceAll(" ", "_") ??
                                            "";
                                        final nav = Navigator.of(context);
                                        nav.pop();
                                        final board = LiveMessageBoards.route(
                                            mention: "@$name");
                                        if (board != null) nav.push(board);
                                      },
                                      image: LiveAssets.mentionNew,
                                    ),
                                  if (Places.entries('chats.open').isNotEmpty &&
                                      widget.userData.id !=
                                          MyDataModel.getInstance().id)
                                    ProfileButtomWidget(
                                      context: context,
                                      title: LiveStrings.message.tr(),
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
                                      image: LiveAssets.messageNew,
                                    ),
                                  if (((widget.roomData.ownerId ==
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
                                    Row(
                                      children: [
                                        AppSpace.md.wBox,
                                        ProfileButtomWidget(
                                          context: context,
                                          title:
                                              LiveStrings.leaveSeat.tr(),
                                          onTap: () async {
                                            if (widget.userData.id ==
                                                MyDataModel.getInstance()
                                                    .id) {
                                              final controller = LiveRoomData.instance.liveController;
                                              if (controller != null) {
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
                                          image: LiveAssets.downArrowNew,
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
                    ),
                  ),
                );
              }),
          if (MyDataModel.getInstance().id != widget.userData.id)
            Positioned(
              right: 30.w,
              top:
                  (hasProfileFrame && halfImageProfile == false) ? 110.h : 15.h,
              child: LiveProfilePermissionMenu(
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
          style: context.bodySmall.colorExt(AppRole.coverBlack),
        ),
      ],
    ),
  );
}

/// The exp the profile owner received: an achieved figure, so it is cut, never rounded up.
@visibleForTesting
String liveReceivedExpText(Object? receiverExp) => AppNum.adaptive(receiverExp, floor: true);
