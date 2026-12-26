import 'package:general/src/components/id_look/id_look_entity.dart';
import 'package:general/src/features/room/room_routes.dart';
import 'package:general/src/features/room/room_strings.dart';
import 'package:general/src/features/room/room_assets.dart';
import 'package:general/src/features/room/room_stage_looks.dart';
import 'package:general/src/core/base/look.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/widgets/multi_tap_card.dart';
import 'package:general/src/features/room/presentation/component/room_header/exit_room/exit_panel.dart' show leaveRoomFromPanel;
import 'package:general/src/features/room/presentation/component/room_header/exit_room/exit_side_panel_overlay.dart';
import 'package:general/src/features/room/presentation/component/room_header/room_intro_bubble.dart';
import 'package:general/src/features/room/presentation/component/room_header/room_share_action.dart';
import 'package:general/src/features/room/presentation/room_minimizer.dart';
import 'package:general/src/features/room/api.dart' show roomCantKeepMessage;
import 'package:general/src/features/room/room.dart';
import 'package:general/src/core/services/connectivity_service.dart';

class RoomHeader extends StatelessWidget {
  final String? specialIdImage;
  final ImageColorEntity? imageColorEntity;

  const RoomHeader({
    super.key,
    this.specialIdImage,
    this.imageColorEntity,
  });


  /// The strip of the people in the room: their faces and the count.
  Widget _visitors() => StreamBuilder<List<UTDParticipant>>(
    stream: RoomService.instance.getUserListStream(),
    builder: (context, snapshot) {
      final visitors =
          snapshot.data ?? RoomService.instance.getAllUsers();
      // Nobody listed yet (the room has not connected): the card's count and faces, so the strip is not empty for the
      // first seconds.
      final card = RoomData.instance.cardVisitors;
      final fromCard = visitors.isEmpty && card != null && card.roomId == RoomData.instance.room.id && card.count > 0;
      return NumberOfVisitor(
        cardCount: fromCard ? card.count : null,
        ownerId: '${RoomData.instance.room.ownerId}',
        vistors: fromCard
            ? [
                for (var i = 0; i < card.images.length; i++)
                  UTDParticipant(id: 'card_$i', name: '', attributes: {'avatar': card.images[i]}),
              ]
            : visitors,
        myDataModel: MyDataModel.getInstance(),
        roomData: RoomData.instance.room,
      );
    },
  );

  @override
  Widget build(BuildContext context) {
    // The record is replaced when the enter-room response lands (the header may have been built from the empty stub of the rooms list), so the header
    // listens to that too, not only to the room being edited.
    return ListenableBuilder(
        listenable: Listenable.merge([OwnerOfRoom.isEditRoom, RoomData.instance.roomVersion, Look.changes]),
        builder: (context, child) {
          final style = roomTopBarStyle;
          return Padding(
            padding: context.paddingOnly(
              start: 8.0,
              end: 8.0,
              bottom: 8.0,
              top: 35.h,
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    RoomTopCapsule(
                      style: style,
                      child: InkWell(
                      onTap: () {
                        if (ConnectivityService().isConnected == true) {
                          context.pushNamedRoute(
                            RoomRoutes.settingScreenRoom,
                            arguments: RoomData.instance.room,
                          );
                        } else {
                          AppToast.error(context, RoomStrings.pleaseCheckInternet.tr());
                        }
                      },
                      child: OwnerOfRoom(
                        roomName:
                            RoomData.instance.roomDataUpdates['room_name'] == ''
                                ? RoomData.instance.room.roomName ?? ''
                                : RoomData.instance
                                        .roomDataUpdates['room_name'] ??
                                    '',
                        roomData: RoomData.instance.room,
                        introRoom:
                            RoomData.instance.roomDataUpdates['room_description'] ??
                                '',
                        roomImg:
                            RoomData.instance.roomDataUpdates['room_img'] == ''
                                ? RoomData.instance.room.roomCover ?? ""
                                : RoomData
                                        .instance.roomDataUpdates['room_img'] ??
                                    "",
                        imageColorEntity: RoomData.instance.room.ownerImageColor ?? imageColorEntity,
                        specialIdImage: RoomData.instance.room.ownerSpecialId ?? specialIdImage,
                      ),
                    )),
                    Padding(
                      padding: context.paddingOnly(top: 10),
                      child: Row(
                        children: [
                          // the compact top bar (the mico room): the visitors take the place of the share button, which is a tile of the tools sheet
                          if (style?.compact == true) ...[_visitors(), AppSpace.md.wBox] else ...[
                            RoomTopCircle(
                              style: style,
                              child: MultiTapCard(
                                onTap: () => shareThisRoom(context),
                                child: Image.asset(
                                  RoomAssets.shareRoom,
                                  width: 20.w,
                                  color: style?.ink?.call() ?? ColorManager.onDark,
                                ),
                              ),
                            ),
                            AppSpace.md.wBox,
                          ],
                          // Minimize (تصغير) beside exit, the exit panel's own
                          // action and gate: shrink into the floating window
                          // and stay connected, as on the UTD layer.
                          RoomTopCircle(
                            style: style,
                            child: MultiTapCard(
                              onTap: () {
                                final cantKeep = roomCantKeepMessage();
                                if (cantKeep != null) {
                                  AppToast.error(context, cantKeep);
                                  return;
                                }
                                RoomMinimizer.minimize(context);
                              },
                              child: Image.asset(
                                RoomAssets.miniRoomIcon,
                                width: 22.w,
                                height: 22.w,
                                color: style?.ink?.call() ?? ColorManager.onDark,
                              ),
                            ),
                          ),
                          AppSpace.md.wBox,
                          RoomTopCircle(
                            style: style,
                            child: InkWell(
                              child: Image.asset(
                                RoomAssets.exitRoomIcon,
                                width: 26.w,
                                height: 26.w,
                                color: style?.ink?.call() ?? ColorManager.onDark,
                              ),
                              onTap: () {
                                if (style?.exitsDirectly == true) {
                                  leaveRoomFromPanel(context, connected: ConnectivityService().isConnected);
                                } else {
                                  ExitSidePanelOverlay.show(context);
                                }
                              },
                            ),
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
                AppSpace.md.hBox,
                // where the room's intro bubble hangs: right ABOVE the room rank (it is drawn in the layer over the seats, see ForegroundWidget); no height
                const RoomIntroAnchor(),
                Row(
                  mainAxisAlignment: MainAxisAlignment.start,
                  children: [
                    RankWidget(roomEntity: RoomData.instance.room),
                    const Spacer(),
                    if (style?.compact != true) _visitors(),
                  ],
                ),
              ],
            ),
          );
        });
  }
}

bool equalsUserLists(
  List<UTDParticipant> prev,
  List<UTDParticipant> next,
) {
  if (prev.length != next.length) return false;
  for (int i = 0; i < prev.length; i++) {
    if (prev[i].id != next[i].id) return false;
  }
  return true;
}
