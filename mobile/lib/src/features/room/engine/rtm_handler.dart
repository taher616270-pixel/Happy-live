import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/engine/room_message_processor.dart';

class RtmHandler {
  final String roomId;
  final String userModelId;
  final bool isHost;
  final TickerProvider tickerProvider;

  /// Kept for backward compatibility but no longer used internally.
  /// Room mode changes are now emitted via [RoomOverlayCubit].
  final VoidCallback? onRoomModeChange;

  late final RoomMessageProcessor _processor;

  RtmHandler({
    required this.roomId,
    required this.userModelId,
    required this.isHost,
    required this.tickerProvider,
    this.onRoomModeChange,
  }) {
    _processor = RoomMessageProcessor(
      roomId: roomId,
      userModelId: userModelId,
      isHost: isHost,
      tickerProvider: tickerProvider,
    );
  }

  /// Set the context supplier so handlers can show dialogs.
  set contextSupplier(BuildContext Function()? supplier) {
    _processor.contextSupplier = supplier;
  }

  /// Enqueue a command string for batched processing.
  void onInRoomCommandReceived(
    String command,
    BuildContext context,
  ) {
    _processor.contextSupplier ??= () => context;
    _processor.onMessage(command);
  }

  /// Enqueue a pre-parsed data channel message for batched processing.
  /// Used with the voice engine's data channel.
  /// [senderIdentity] is the kit frame's sender (null = server API).
  void onDataReceived(
    Map<String, dynamic> data,
    BuildContext context, {
    required String? senderIdentity,
  }) {
    _processor.contextSupplier ??= () => context;
    _processor.onDataMessage(data, senderIdentity: senderIdentity);
  }

  void updateTickerProvider(TickerProvider tp) {
    _processor.updateTickerProvider(tp);
  }

  void dispose() {
    _processor.dispose();
  }
}
