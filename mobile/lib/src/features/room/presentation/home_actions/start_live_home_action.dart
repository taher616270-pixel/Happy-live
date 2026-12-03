import 'package:general/src/features/room/room_state_manager.dart';
import 'package:general/src/features/room/room_config.dart';
import 'package:flutter/material.dart';
import 'package:general/src/core/ui/color_manager.dart';
import 'package:easy_localization/easy_localization.dart' show StringTranslateExtension;
import 'package:general/src/features/room/room_strings.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/constants/extensions.dart';
import 'package:general/src/core/services/dependency_injection_service.dart';
import 'package:general/src/core/widgets/multi_tap_card.dart';
import 'package:general/src/features/room/presentation/my_rooms/bloc/fetch_my_room_data_bloc.dart';
import 'package:general/src/features/room/presentation/my_rooms/bloc/fetch_my_room_data_state.dart';
import 'package:general/src/core/utils/methods.dart';
import 'package:general/src/features/room/data/model/my_rooms_model.dart';
import 'package:general/src/features/room/presentation/owned_room_entry.dart';
import 'package:general/src/features/room/presentation/room_controller.dart';

/// The home header's "start a room" button: put the signed-in user in their own room.
///
/// Leaves a minimized room first — the room widget is still mounted over the app, and entering another one on top of it strands the old session — then goes straight into
/// the owned audio room via [enterOwnedRoom]. There is no "room or live" chooser any more (owner 11-27: two icons, two pages): the live feature has its own
/// `start_live_broadcast` button that starts a broadcast.
Future<void> startFromHomeHeader(
    BuildContext context, MyRoomsModel? rooms) async {
  if (RoomData.instance.utdController?.minimize.isMinimizing ?? false) {
    final navContext = SafeNavigator.context;
    if (navContext == null) return;
    await di<RoomStateManager>().exitRoomBounded(navContext);
  }

  enterOwnedRoom(context, rooms?.audio);
}

/// Id of the action; the home headers key their glyph for it by the same text.
const String startLiveActionId = 'start_live';

/// The header button that opens the user's own room (the audio rooms' button: the Audio page's, and a header that draws both pages' buttons beside the live camera).
/// Each home header draws it with its own icon (it passes a glyph for [startLiveActionId]); a header that passes none gets a plus. It appears once the user's own
/// rooms have loaded, and only while the server has audio rooms switched on.
final HomeAction startLiveHomeAction = HomeAction(
  id: startLiveActionId,
  order: 10,
  feature: 'voice_rooms',
  // the panel changes it (icons page, `voice_rooms.home.open_room`): the upload wins, the header's own glyph stays under it until it has loaded
  iconKey: 'voice_rooms.home.open_room',
  builder: (context) {
    if (!RoomConfig.audioRoomsEnabled) {
      return const SizedBox.shrink();
    }
    final style = HomeActionStyle.of(context);
    return BlocBuilder<FetchMyRoomDataBloc, FetchMyRoomDataState>(
      bloc: di<FetchMyRoomDataBloc>(),
      buildWhen: (prev, curr) => prev.requestState != curr.requestState,
      builder: (context, state) {
        if (!state.requestState.isLoaded) return const SizedBox.shrink();
        return MultiTapCard(
          onTap: () => startFromHomeHeader(context, state.rooms),
          child: style.glyph(
            startLiveActionId,
            (color, size) => Semantics(
              button: true,
              label: RoomStrings.startLive.tr(),
              excludeSemantics: true,
              // a picture takes no tap of its own (the old glyph was a text, which does): the box under it is what the tap lands on
              child: ColoredBox(
                color: ColorManager.transparent,
                child: Icon(Icons.add_circle_outline, color: color, size: size),
              ),
            ),
          ),
        );
      },
    );
  },
);
