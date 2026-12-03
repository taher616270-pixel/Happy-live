import 'package:general/src/components/utd_stream/room_hive.dart' show RoomHive;
import 'package:general/src/features/live/presentation/widgets/live_side_tools.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/animated_media/entro_signal.dart';
import 'package:general/src/features/live/api.dart';
import 'package:general/src/features/live/presentation/live_entered_scene.dart';
import 'package:general/src/features/live/presentation/live_room_data.dart';
import 'package:utd_live_room_kit/utd_live_room_kit.dart' as live;
import 'package:general/src/features/live/engine/live_handler/live_handler_bloc.dart';
import 'package:general/src/features/live/engine/live_handler/live_handler_states.dart';
import 'package:general/src/features/live/engine/show_entro_widget.dart';

/// The live (video) room's foreground overlay — its own copy, forked off the
/// audio `ForegroundWidget`. It renders the gift / lucky-gift / entry-effect /
/// super-boom overlays and the side action column, driven by the shared,
/// controller-agnostic gift blocs.
///
/// Differences from the audio overlay:
/// - Entry + RTM are driven by the LIVE controller's connection (the live room
///   never goes through `LiveHandlerBloc`), via [LiveRoomData].
/// - No CP seat grid, music widget, PK overlays, or seat-based gift animations
///   (those are audio-room/seat concepts).
class LiveForegroundWidget extends StatefulWidget {
  final String roomId;
  final String userId;
  final bool isHost;

  /// Opens the gift sheet (used by the lucky-box icon).

  const LiveForegroundWidget({
    super.key,
    required this.roomId,
    required this.userId,
    required this.isHost,
  });

  @override
  State<LiveForegroundWidget> createState() => _LiveForegroundWidgetState();
}

class _LiveForegroundWidgetState extends State<LiveForegroundWidget>
    with TickerProviderStateMixin {
  bool _enteredHandled = false;
  VoidCallback? _connListener;
  live.UTDRoomController? _attached;

  @override
  void initState() {
    super.initState();
    LiveRoomData.instance.liveControllerNotifier.addListener(
      _onControllerChanged,
    );
    _attach(LiveRoomData.instance.liveController);

    // Re-entering an already-connected room (restored from minimize): the entry
    // sequence already ran, so don't replay it — just make sure RTM is wired.
    if (LiveRoomData.instance.liveController?.isConnected ?? false) {
      _enteredHandled = true;
      _startRtm();
    } else {
      _handleConnection();
    }
  }

  void _onControllerChanged() {
    _attach(LiveRoomData.instance.liveController);
    _handleConnection();
  }

  void _attach(live.UTDRoomController? c) {
    if (c == null || _connListener != null) return;
    _connListener = _handleConnection;
    _attached = c;
    c.connectionState.addListener(_connListener!);
  }

  void _handleConnection() {
    final c = LiveRoomData.instance.liveController;
    if (c == null || !c.isConnected || _enteredHandled) return;
    // Race guard (Crashlytics: "Null check operator used on a null value" in
    // onEnterLiveRoomSuccess): the engine can finish connecting BEFORE the
    // enter_room HTTP response has been applied to LiveRoomData.room.
    // onEnterLiveRoomSuccess reads `room` (id/gift price), so running it now
    // would crash AND permanently skip loadSecondaryData + the joinRoom
    // announcement (because _enteredHandled would already be true). Defer the
    // whole entry sequence; the EnterLiveSuccesMessageState listener below
    // re-invokes this method right after it assigns the room, at which point
    // both conditions (connected + room set) hold and it runs exactly once.
    if (LiveRoomData.instance.roomOrNull == null) return;
    _enteredHandled = true;
    _startRtm();
    LiveRoomData.instance.onEnterLiveRoomSuccess();
    if (_connListener != null) {
      c.connectionState.removeListener(_connListener!);
      _connListener = null;
    }
  }

  void _startRtm() {
    LiveRoomData.instance.initRtm(
      roomId: widget.roomId,
      userModelId: widget.userId,
      isHost: widget.isHost,
      tickerProvider: this,
    );
  }

  @override
  void dispose() {
    LiveRoomData.instance.liveControllerNotifier.removeListener(
      _onControllerChanged,
    );
    if (_connListener != null) {
      _attached?.connectionState.removeListener(_connListener!);
      _connListener = null;
    }
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return MultiBlocListener(
      listeners: [
        BlocListener<LiveHandlerBloc, LiveHandlerStates>(
          bloc: di<LiveHandlerBloc>(),
          listener: (context, state) {
            if (state is EnterLiveSuccesMessageState) {
              final scene = liveEnteredScene(state.room);
              runLiveSessionListeners((hook) => hook.onEnter?.call(scene));
              RoomHive.saveRoom(
                data: {
                  "name": state.room.title ?? "",
                  "ownerId": state.room.ownerId,
                  "id": state.room.streamId,
                  "cover": state.room.cover,
                  "intro": state.room.intro,
                  "giftPrice": state.room.giftPrice,
                },
                id: state.room.streamId.toString(),
              );

              LiveRoomData.instance.room = state.room;
              // The engine may have connected while enter_room was in flight —
              // _handleConnection deferred the entry sequence until the room
              // was assigned. Run it now (no-op if already handled or still
              // disconnected).
              _handleConnection();
            }
          },
        ),
      ],
      child: Stack(
        children: [
          _buildSideColumn(context),
          for (final overlay in liveOverlays.visible())
            overlay.builder(
              context,
              LiveSceneContext(
                streamId: widget.roomId,
                ownerId: '${LiveRoomData.instance.roomOrNull?.ownerId ?? ''}',
                isHost: widget.isHost,
                isLive: true,
              ),
            ),
          for (final layer in liveMessageLayerSlot.visible())
            layer.builder(
              context,
              LiveMessageContext(
                roomId: widget.roomId,
                ownerId: '${LiveRoomData.instance.roomOrNull?.ownerId ?? ''}',
                isHost: widget.isHost,
              ),
            ),
          _buildEntro(),
          // Room bomb video overlay intentionally absent — the bomb is an
          // AUDIO-room exclusive feature (owner, 2026-06-11).
        ],
      ),
    );
  }

  // ── Side action column (super boom, games, events carousel, lucky box) ──
  Widget _buildSideColumn(BuildContext context) {
    return Positioned(
      bottom: 65.h,
      right: Directionality.of(context) == TextDirection.rtl ? null : 5.w,
      left: Directionality.of(context) == TextDirection.rtl ? 5.w : null,
      child: Column(
        mainAxisAlignment: MainAxisAlignment.end,
        children: [
          // Room bomb (super boom) is an AUDIO-room exclusive feature — it
          // must not show in the live stream (owner, 2026-06-11).
          LiveSideTools(streamId: widget.roomId, isHost: widget.isHost),
          AppSpace.lg.hBox,
          for (final tool in liveTools.visible().where(
              (t) => t.placement == LiveToolPlacement.floating))
            tool.builder(
              context,
              LiveSceneContext(
                streamId: widget.roomId,
                ownerId: '${LiveRoomData.instance.roomOrNull?.ownerId ?? ''}',
                isHost: widget.isHost,
                isLive: true,
              ),
            ),
        ],
      ),
    );
  }

  Widget _buildEntro() {
    return ValueListenableBuilder<Map<String, dynamic>?>(
      valueListenable: EntroSignal.showEntro,
      builder: (context, data, _) {
        if (data != null &&
            data['wappelImage'] != null &&
            data['wappelImage'] != "") {
          return Positioned(
            bottom: 300.h,
            child: RepaintBoundary(
              // New entrance = new State, so initState starts its animation
              // even when the signal swaps value-to-value (app#146).
              child: ShowEntroWidget(key: ObjectKey(data), userIntroData: data),
            ),
          );
        }
        return const SizedBox();
      },
    );
  }
}
