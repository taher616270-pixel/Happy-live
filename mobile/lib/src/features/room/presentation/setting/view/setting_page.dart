import 'package:general/src/features/room/room_text_filter.dart';
import 'package:general/src/components/id_look/id_view.dart';
import 'package:general/src/components/id_look/decorated_id_view.dart';
import 'package:general/src/core/base/place_actions.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/components/user_tiers/user_tiers.dart';
import 'package:general/src/components/id_look/id_look_of_user.dart';
import 'package:general/src/features/room/room_state_manager.dart';
import 'package:general/src/features/room/room_strings.dart';
import 'dart:io';

import 'package:flutter/cupertino.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/presentation/component/room_header/room_information/user_row_widget.dart';
import 'package:general/src/features/room/presentation/setting/view/component/type_image_pick_dialog.dart';
import 'package:general/src/features/room/presentation/setting/view/widgets/room_chat_tabs_row.dart';
import 'package:general/src/features/room/presentation/setting/view/widgets/room_info_widgets.dart';
import 'package:general/src/features/room/presentation/setting/view/widgets/room_settings_sections.dart';
import 'package:general/src/features/room/room.dart';
import 'package:general/src/features/profile/profile_reads.dart';

part '../../admins_in_room/view/admins_room_page.dart';

part 'component/add_room_live_pic.dart';

part 'component/edit_name_intro_screen.dart';


part 'widgets/row_builder_widget.dart';

class SettingScreen extends StatelessWidget {
  final EnterRoomModel roomData;

  const SettingScreen({super.key, required this.roomData});

  bool get _isOwner => roomData.ownerId == MyDataModel.getInstance().id;

  bool get _isOwnerOrAdmin =>
      _isOwner ||
      RoomData.instance.adminsInRoom
          .containsKey(MyDataModel.getInstance().id.toString());

  /// The live value the owner just edited, else what the room was entered with.
  String _live(String key, String? entered) {
    final updated = RoomData.instance.roomDataUpdates[key];
    return (updated == null || updated.isEmpty) ? (entered ?? '') : updated;
  }

  @override
  Widget build(BuildContext context) {
    return MediaQuery(
      data: MediaQueryData.fromView(View.of(context)),
      child: DefaultTabController(
        length: 2,
        child: AppScaffold(
          backgroundColor: roomInfoPageBg,
          appBar: AppBarWidget(
            title: RoomStrings.roomInformation.tr(),
          ),
          body: Column(
            children: [
              Container(
                color: roomInfoPageBg,
                child: AppTabBar(activeColor: roomInfoText, inactiveColor: PinnedColors.secondaryText, activeStyle: context.bodyMedium.w700.colorExt(roomInfoText), inactiveStyle: context.bodyMedium.w500.colorExt(roomInfoText), tabs: [
                    Tab(text: RoomStrings.room.tr()),
                    Tab(text: RoomStrings.adminsTool.tr()),
                  ]),
              ),
              Expanded(
                child: AppTabPages(children: [
                    _roomTab(context),
                    AdminsRoomPage(
                      ownerId: roomData.ownerId.toString(),
                      isRoomManager: true,
                    ),
                  ]),
              ),
            ],
          ),
        ),
      ),
    );
  }

  // ───────────────────────── Room tab ─────────────────────────
  // Password / Background(theme) / Manager / Charisma were REMOVED here — they
  // live in the room Tools sheet now. Keeps: header card, owner, name, notice,
  // activity, level, the sections features add.
  Widget _roomTab(BuildContext context) {
    return SingleChildScrollView(
      padding: EdgeInsets.all(roomInfoGap),
      child: ValueListenableBuilder(
        valueListenable: OwnerOfRoom.isEditRoom,
        builder: (context, _, __) {
          final name = _live('room_name', roomData.roomName);
          final intro = _live('room_description', roomData.roomDescription);
          final cover = _live('room_img', roomData.roomCover);
          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              _headerCard(context, name: name, cover: cover),
              SizedBox(height: roomInfoGap),
              RoomInfoGroup(
                caption: RoomStrings.owner.tr(),
                children: [_ownerRow(context)],
              ),
              SizedBox(height: roomInfoGap),
              RoomInfoGroup(
                children: [
                  RoomInfoRow(
                    icon: Icons.meeting_room_outlined,
                    title: RoomStrings.roomName.tr(),
                    value: name,
                    onTap: _isOwner
                        ? () => showAppBottomSheet(context, bare: true, child: EditNameIntroScreen(
                                  room: roomData,
                                  title: RoomStrings.roomName.tr()),
                            )
                        : null,
                  ),
                  if (_isOwner || intro.trim().isNotEmpty)
                    RoomInfoRow(
                      icon: Icons.campaign_outlined,
                      title: RoomStrings.roomNotice.tr(),
                      value: intro,
                      onTap: _isOwner
                          ? () => showAppBottomSheet(context, bare: true, child: EditNameIntroScreen(
                                    room: roomData,
                                    title: RoomStrings.roomNotice.tr()),
                              )
                          : null,
                    ),
                ],
              ),
              SizedBox(height: roomInfoGap),
              RoomInfoGroup(
                children: [
                  if (_isOwnerOrAdmin && PlaceActions.available('levels.room_page'))
                    RoomInfoRow(
                      icon: Icons.trending_up_rounded,
                      title: RoomStrings.roomLevel.tr(),
                      onTap: () =>
                          Places.call('levels.room_page', {'context': context}),
                    ),
                  RoomSettingsSections(
                    roomId: roomData.id ?? 0,
                    isOwner: _isOwner,
                  ),
                  if (_isOwner) RoomChatTabsRow(roomId: roomData.id ?? 0),
                ],
              ),
            ],
          );
        },
      ),
    );
  }

  Widget _headerCard(BuildContext context,
      {required String name, required String cover}) {
    final size = 96.w;
    return Container(
      width: double.infinity,
      padding: EdgeInsets.all(roomInfoGap),
      decoration: BoxDecoration(
        color: PinnedColors.card,
        borderRadius: BorderRadius.circular(AppRadius.lg.r),
      ),
      child: Column(
        children: [
          SizedBox(
            width: size,
            height: size,
            child: Stack(
              clipBehavior: Clip.none,
              children: [
                Positioned.fill(
                  child: ClipRRect(
                    borderRadius: BorderRadius.circular(AppRadius.lg.r),
                    child: _isOwner
                        ? _AddRoomLivePic(
                            roomCover: cover,
                            ownerId: roomData.ownerId.toString(),
                            size: size,
                          )
                        : ImageViewWidget(
                            width: size,
                            height: size,
                            radius: 0,
                            boxFit: BoxFit.cover,
                            url: cover,
                          ),
                  ),
                ),
                if (_isOwner)
                  PositionedDirectional(
                    key: const Key('room_info_cover_edit_badge'),
                    bottom: -2,
                    end: -2,
                    child: IgnorePointer(
                      child: Container(
                        width: 28.w,
                        height: 28.w,
                        decoration: BoxDecoration(
                          color: PinnedColors.gold,
                          shape: BoxShape.circle,
                          border: Border.all(
                              color: PinnedColors.card, width: 2),
                        ),
                        child: Icon(Icons.camera_alt_rounded,
                            size: 16.sp, color: PinnedColors.buttonText),
                      ),
                    ),
                  ),
              ],
            ),
          ),
          AppSpace.md.hBox,
          Text(
            name,
            key: const Key('room_info_header_name'),
            textAlign: TextAlign.center,
            style: context.bodyLarge.w700.size(20).colorExt(roomInfoText),
          ),
          AppSpace.sm.hBox,
          DecoratedIdView(
            value: roomData.uidOwnerRoom ?? '',
            color: roomData.ownerImageColor?.color,
            animation: roomData.ownerImageColor?.animation,
            copyable: true,
            textStyle: context.bodyMedium.w400
                .colorExt(PinnedColors.secondaryText)
                .copyWith(fontSize: AppText.preview(context).fontSize!),
          ),
        ],
      ),
    );
  }

  Widget _ownerRow(BuildContext context) {
    final id = roomData.ownerId;
    return InkWell(
      onTap: () {
        if (id == null || id == 0) return;
        Methods().userProfileNavigator(
          context: context,
          userId: id.toString(),
        );
      },
      child: Padding(
        padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w, vertical: AppSpace.sm.h),
        child: Row(
          children: [
            UserImage(
              shape: AvatarShape.person,
              image: roomData.ownerImage ?? '',
              displayName: roomData.ownerName ?? '',
              imageSize: 40,
            ),
            AppSpace.md.wBox,
            Expanded(
              child: Text(
                roomData.ownerName ?? '',
                key: const Key('room_info_owner_name'),
                style: context.bodyMedium.w600.size(15).colorExt(roomInfoText),
              ),
            ),
            AppSpace.sm.wBox,
            Icon(
              Icons.arrow_forward_ios_rounded,
              size: 14.sp,
              color: PinnedColors.secondaryText,
            ),
          ],
        ),
      ),
    );
  }
}
