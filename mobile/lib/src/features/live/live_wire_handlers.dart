import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/live/engine/live_scene.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/live/live_session_impl.dart';
import 'package:general/src/features/live/presentation/taps/live_taps_controller.dart';

/// The live room's own frames on the room wire (tap hearts, broadcast meta
/// edits). The room hands them over by type; each checks it is in a live.

/// Peer pulse (lossy): someone else's tap burst — bump the shared estimate and
/// render a few hearts. The sender renders its own locally.
final liveTapPulseHandler = LiveWireHandler(
  id: 'live_tap_pulse',
  feature: 'live',
  handle: (message) {
    if (!Places.flag('room.stage', 'inVideoRoom')) return;
    final sender = message.data['s']?.toString() ?? '';
    if (sender == MyDataModel.getInstance().id.toString()) return;
    LiveTapsController.instance
        .onRemotePulse(int.tryParse('${message.data['c'] ?? 0}') ?? 0);
  },
);

/// Backend's official total: everyone snaps to the same number.
final liveTapsTotalHandler = LiveWireHandler(
  id: 'live_taps_total',
  feature: 'live',
  handle: (message) {
    if (!Places.flag('room.stage', 'inVideoRoom')) return;
    // the backend's number only: a viewer could otherwise publish any total
    if (!message.fromServer) return;
    LiveTapsController.instance
        .onOfficialTotal(int.tryParse('${message.data['total'] ?? 0}') ?? 0);
  },
);

/// Host edited the broadcast's name/intro/cover mid-stream (the live settings
/// sheet): apply to the local room model and poke the participants stream so
/// the header/details sheet rebuild.
final liveMetaUpdatedHandler = LiveWireHandler(
  id: 'live_meta_updated',
  feature: 'live',
  handle: (message) {
    if (!Places.flag('room.stage', 'inVideoRoom')) return;
    if (!liveMetaFrameIsTheHosts(message)) return;
    liveSession.applyMeta(
      name: message.data['n']?.toString(),
      description: message.data['i']?.toString(),
      cover: message.data['c']?.toString(),
    );
  },
);

/// A meta edit counts only from the host: the identity the room proved for the publisher is the owner's id (any other member could
/// otherwise rename the broadcast on every screen). A server frame is as good.
bool liveMetaFrameIsTheHosts(LiveMessage message, {int? owner}) =>
    liveFrameIsTheHosts(fromServer: message.fromServer, senderId: message.senderId, owner: owner);

/// The one rule for a frame that only the host (or the server) may publish: the identity the room proved for the publisher is the owner's id.
bool liveFrameIsTheHosts({required bool fromServer, required String? senderId, int? owner}) {
  if (fromServer) return true;
  owner ??= liveSession.ownerId;
  final sender = int.tryParse(senderId ?? '');
  return owner != null && sender != null && sender == owner;
}

final List<LiveWireHandler> liveBuiltInWireHandlers = [
  liveTapPulseHandler,
  liveTapsTotalHandler,
  liveMetaUpdatedHandler,
];
