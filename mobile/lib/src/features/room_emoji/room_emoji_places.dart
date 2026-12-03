import 'package:general/src/features/room/room_controls_looks.dart';
import 'package:general/src/features/room_emoji/room_emoji_strings.dart';
import 'package:flutter/material.dart';
import 'package:general/src/core/base/internal_slot.dart';
import 'package:general/src/features/room/api.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/api.dart';
import 'package:general/src/features/room/room.dart';
import 'package:general/src/features/room_emoji/presentation/buttons/emojie_button.dart';
import 'package:general/src/features/room_emoji/presentation/buttons/emojie_controller.dart';
import 'package:general/src/features/room_emoji/presentation/buttons/emojie_widget.dart';
import 'package:general/src/features/room_emoji/presentation/manager/emojie_bloc.dart';
import 'package:get_it/get_it.dart';
import 'package:general/src/features/animated_media/widgets/cache_svga_widget.dart';
import 'package:general/src/features/animated_media/widgets/cache_vap_widget.dart';
import 'package:general/src/features/animated_media/widgets/cache_alpha_widget.dart';
import 'package:general/src/features/animated_media/widgets/cache_video_widget.dart';
import 'package:general/src/core/services/connectivity_service.dart';
import 'package:general/src/features/room/presentation/component/buttons/basic_tool/basic_tool_dialog.dart';

/// The emoji a member shows over his seat: the layer the seat draws over the avatar.
final InternalSlot<Widget Function(BuildContext, RoomSeatContext)> roomEmojiSeatOverlay =
    InternalSlot<Widget Function(BuildContext, RoomSeatContext)>(
  id: 'emoji',
  order: 10,
  feature: 'emoji',
  builder: (context, seat) => Positioned.fill(
    child: ValueListenableBuilder<int>(
      valueListenable: EmojieController.updateEmojie,
      builder: (context, _, __) {
        final emoji = EmojieController.emojies.value[seat.userId]?.emojie;
        final type = EmojieController.emojies.value[seat.userId]?.type;
        if (emoji == null) return const SizedBox();
        final size = seat.avatarSize;
        return type == "svga"
            ? CacheSvgaWidget(url: emoji, height: size, width: size)
            : type == "vap"
                ? CachedVapWidget(url: emoji, height: size, width: size)
                : type == "alpha"
                    ? CacheAlphaWidget(url: emoji, height: size, width: size)
                    : type == "mp4"
                        ? CacheVideoWidget(videoUrl: emoji, height: size, width: size)
                        : ImageViewWidget(
                            skipLoadingPlaceholder: true,
                            url: emoji,
                            height: size,
                            width: size,
                            radius: 50,
                            boxFit: BoxFit.scaleDown,
                          );
      },
    ),
  ),
);

/// The message that carries a shown emoji: the emoji of the sender over his seat.
class _EmojiMessageHandler implements RoomWireRouteHandler {
  @override
  void handle(CategorizedMessage message, BuildContext? context) {
    final c = message.payload[messageContent];
    // an emoji is shown over the seat of the person who sent it: the id the room proved is the id the frame names (nobody sends an emoji in another's name)
    if (!message.fromServer && message.senderIdentity != c['id_user']?.toString()) return;
    EmojieController().showingEmojie(
      userId: c["id_user"].toString(),
      emojieData: EmojieData(
        emojie: c['emoji'].toString(),
        emojieId: c['id'],
        length: c['t_length'],
        type: c['type'],
      ),
      timeEmojie: c['t_length'],
    );
  }

  @override
  void updateTickerProvider(TickerProvider tickerProvider) {}
}

final RoomWireRoute roomEmojiWireRoute = RoomWireRoute(
  id: 'emoji',
  feature: 'emoji',
  types: {EmojieController.showEmojie},
  create: (_) => _EmojiMessageHandler(),
);

/// Leaving the room clears what is shown and the emoji bloc.
final RoomSessionListener roomEmojiSession = RoomSessionListener(
  id: 'emoji',
  feature: 'emoji',
  cleanup: () {
    EmojieController.reset();
    GetIt.I.resetLazySingleton<EmojieBloc>();
  },
);

/// The emoji button of the bottom bar: next to the microphone in the default look for a member on a seat. A tool that has a button in the bar has no tile in the tools sheet
/// (owner 11-27: "why repeat").
final InternalSlot<RoomBarButton> roomEmojiBarButton = InternalSlot<RoomBarButton>(
  id: 'emoji',
  order: 20,
  feature: 'emoji',
  builder: RoomBarButton(
    newLook: RoomBarAnchor.actions,
    defaultLook: RoomBarAnchor.beforeMic,
    staysInCompactBar: true,
    build: (context, viewer) => const EmoijeButton(),
  ),
);

void registerRoomEmojiPlaces() {
  roomBarButtonSlot.register(roomEmojiBarButton);
  roomSeatOverlaySlot.register(roomEmojiSeatOverlay);
  roomWireRoutes.register(roomEmojiWireRoute);
  roomSessionListeners.register(roomEmojiSession);
}
