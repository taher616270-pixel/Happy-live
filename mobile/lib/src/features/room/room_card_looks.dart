import 'package:flutter/widgets.dart';

import 'package:general/src/core/base/look.dart';
import 'package:general/src/core/widgets/multi_tap_card.dart';
import 'package:general/src/features/room/domain/entities/room_entity.dart';
import 'package:general/src/features/room/home_looks/chip_filters/components/glass_room_card.dart';
import 'package:general/src/features/room/home_looks/header_tabs/components/flat_room_card.dart';
import 'package:general/src/features/room/home_looks/mico/mico_room_card.dart';
import 'package:general/src/features/room/home_looks/snapy/snapy_room_card.dart';
import 'package:general/src/features/room/presentation/home_rooms/enter_audio_room.dart';
import 'package:general/src/features/room/presentation/home_rooms/view/new_room_card_widget.dart';

/// The room card of the home's lists. The rooms own the point and every way of drawing it; `Modules/VoiceRooms/feature.json` declares the
/// same text with the ways it can look (slot `theme_looks`), and the themes feature only picks one of them by name. `classic` is the
/// default ([NewRoomCardWidget]) and is never registered.
const String roomsCardPoint = 'voice_rooms.card';

/// The ids the server declares for [roomsCardPoint] besides `classic`.
const String roomsCardFlat = 'flat';
const String roomsCardGlass = 'glass';
const String roomsCardMico = 'mico';
const String roomsCardSnapy = 'snapy';

/// How a look draws the card: a builder given the card it replaces (its room, tap, frame and rank).
typedef RoomCardLook = Widget Function(RoomsCard card);

/// Puts the rooms' own looks of the card into the base's look registry. Idempotent: a logout re-registers the modules.
void registerRoomCardLooks() {
  lookRegistry
    ..register(const LookRegistration<RoomCardLook>(point: roomsCardPoint, look: roomsCardFlat, value: _flat))
    ..register(const LookRegistration<RoomCardLook>(point: roomsCardPoint, look: roomsCardGlass, value: _glass))
    ..register(const LookRegistration<RoomCardLook>(point: roomsCardPoint, look: roomsCardMico, value: _mico))
    ..register(const LookRegistration<RoomCardLook>(point: roomsCardPoint, look: roomsCardSnapy, value: _snapy));
}

Widget _flat(RoomsCard c) => FlatRoomCard(roomEntity: c.roomEntity, onTap: c.onTap, isShowSVGA: c.isShowSVGA, rank: c.rank);

Widget _mico(RoomsCard c) => MicoRoomCard(roomEntity: c.roomEntity, onTap: c.onTap, isShowSVGA: c.isShowSVGA, rank: c.rank);

Widget _snapy(RoomsCard c) => SnapyRoomCard(roomEntity: c.roomEntity, onTap: c.onTap);

Widget _glass(RoomsCard c) => GlassRoomCard(roomEntity: c.roomEntity, onTap: c.onTap, isShowSVGA: c.isShowSVGA, rank: c.rank);

/// One room of a list, drawn in the look chosen now for [roomsCardPoint] (the classic card when none is chosen). [onTap] null enters the
/// audio room; [isShowSVGA] and [rank] ask for the podium frame.
class RoomsCard extends StatelessWidget {
  const RoomsCard({super.key, required this.roomEntity, this.onTap, this.isShowSVGA = false, this.rank});

  final RoomEntity roomEntity;
  final VoidCallback? onTap;
  final bool isShowSVGA;
  final int? rank;

  @override
  Widget build(BuildContext context) => LookBuilder<RoomCardLook>(
        point: roomsCardPoint,
        builder: (context, look) =>
            look?.call(this) ??
            MultiTapCard(
              onTap: onTap ?? () => enterAudioRoom(context, roomEntity),
              child: NewRoomCardWidget(roomEntity: roomEntity, isShowSVGA: isShowSVGA, rank: rank),
            ),
      );
}
