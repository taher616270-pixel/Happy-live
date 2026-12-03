import 'package:dio/dio.dart';
import 'package:flutter/foundation.dart';
import 'package:general/main.dart' show navKey;
import 'package:general/src/core/index.dart';
import 'package:general/src/core/model/my_data_model.dart';
import 'package:general/src/core/network/dio_factory.dart';
import 'package:general/src/features/room/presentation/room_controller.dart' show RoomData;
import 'package:general/src/features/room/engine/stream_token_service.dart';
import 'package:general/src/features/room/room_end_points.dart';
import 'package:general/src/features/room/room_panel.dart';
import 'package:general/src/features/room/room_strings.dart';

/// The layout the host picks inside the room is changed in the engine by the kit's `setupSeats`, which never reaches our server: a new session of the room then came back with the
/// layout the room was created with (the server hands the saved `rooms.mode` to the engine with every token). Once `setupSeats` has worked, the owner tells our server which layout the
/// room has now (`POST change_room_mode`).
///
/// Only the owner (the layout picker is theirs only, and so is the route). When the save fails the engine is left as it is and the failure is only logged: the next session of the
/// room then gets the last layout that was saved.
///
/// The saves go one after the other, and the LAST pick wins: two picks in a row never race to the server (the older one could land last), and an older pick that has not been sent yet is
/// dropped when a newer one has already worked in the engine.
abstract final class RoomLayoutSave {
  const RoomLayoutSave._();

  static int _picks = 0;
  static int _newestWorked = 0;
  static Future<void> _sending = Future<void>.value();

  /// The layout our server holds for the room: what the room had when the first pick was made, then each layout the server confirmed.
  static String? _saved;

  /// What the user is told when the server refused a layout the engine already has and the seats went back (the text is translated by the caller's `.tr()`).
  @visibleForTesting
  static void Function(String message) tell = (message) => AppToast.warning(navKey.currentContext, message.tr());

  @visibleForTesting
  static void resetForTest() {
    _picks = 0;
    _newestWorked = 0;
    _sending = Future<void>.value();
    _saved = null;
  }

  /// The layout the engine goes back to when the server refused [refused]: the one our server holds, if it is still open, else the default.
  static String _backTo(String refused) {
    final saved = _saved;
    if (saved != null && saved != refused && RoomPanel.isModeEnabled(saved)) return saved;
    return '3';
  }

  /// Puts the engine back on [modeId] (`setupSeats`, as the picker does). Not a pick: nothing is saved, the server already holds it.
  static Future<bool> _backInEngine(String modeId) async {
    final controller = RoomData.instance.utdController;
    if (controller == null) return false; // the room is closed: nothing to put back, nobody to tell
    return controller.seatController.setupSeats(
      identity: MyDataModel.getInstance().id.toString(),
      seatCount: controller.resolveMode(modeId).seatCount,
      seatMode: controller.seatController.seatMode.value,
      modeId: modeId,
    );
  }

  /// Waits for [setup] (the kit's `setupSeats`); on true, saves [modeId] as the room's layout. Never throws.
  static Future<void> afterSetup(Future<bool> setup, {required String modeId}) async {
    final mine = ++_picks;
    _saved ??= RoomData.instance.roomOrNull?.mode?.toString();
    try {
      if (!await setup) return;
      if (mine > _newestWorked) _newestWorked = mine;
      final room = RoomData.instance.roomOrNull;
      if (room == null) return;
      final me = MyDataModel.getInstance().id?.toString();
      if (me != room.ownerId.toString()) return;
      final roomId = room.id;
      final send = _sending.then((_) async {
        if (mine < _newestWorked) return; // a newer layout is already in the engine: it saves itself, this one would only be overwritten
        Future<void> post() async {
          await di<DioFactory>().post(RoomEndPoints.changeRoomMode, data: {'room_id': roomId, 'mode': modeId});
          _saved = modeId;
        }

        try {
          await post();
        } on DioException catch (e, s) {
          if (e.response?.statusCode == 404) {
            // The server refused it (the layout was switched off meanwhile): the engine must not keep a layout the room cannot have. Only if this is still the newest pick.
            Methods.printLog('Room layout refused by the server: $modeId');
            if (mine >= _newestWorked) {
              final target = _backTo(modeId);
              final back = await _backInEngine(target);
              // a newer pick that worked while the seats were going back is the layout now: the notice would be about a layout nobody has any more
              if (back && mine >= _newestWorked) {
                // the room is on [target] now: that is the layout a next refusal goes back to (the default, when the one the server held was closed)
                _saved = target;
                tell(RoomStrings.layoutNotAvailable);
              }
            }
          } else if (StreamTokenService.isNetworkFailure(e)) {
            // The network was down: one more try when it is back, in this same queue; a newer pick that worked meanwhile makes it pointless.
            // the wait ends at once when the room is closed (the controller is nulled on exit)
            if (await StreamTokenService.awaitNetwork(isCancelled: () => RoomData.instance.utdController == null) && mine >= _newestWorked) {
              try {
                await post();
              } catch (e2, s2) {
                Methods.printLog('Room layout not saved after the network came back: $e2');
                Methods.recordNonFatal(e2, s2, reason: 'RoomLayoutSave.retry');
              }
            }
          } else {
            Methods.printLog('Room layout not saved: $e');
            Methods.recordNonFatal(e, s, reason: 'RoomLayoutSave.afterSetup');
          }
        } catch (e, s) {
          Methods.printLog('Room layout not saved: $e');
          Methods.recordNonFatal(e, s, reason: 'RoomLayoutSave.afterSetup');
        }
      });
      _sending = send;
      await send;
    } catch (e, s) {
      Methods.printLog('Room layout not saved: $e');
      Methods.recordNonFatal(e, s, reason: 'RoomLayoutSave.afterSetup');
    }
  }
}
