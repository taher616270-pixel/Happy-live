import 'package:general/src/features/room/engine/agora_config.dart';
import 'package:general/src/features/room/engine/agora_room_controller.dart';
import 'package:general/src/components/id_look/id_look_entity.dart';
import 'package:general/src/components/utd_stream/room_hive.dart';
import 'package:general/src/features/room/room_state_manager.dart';
import 'package:general/src/features/room/presentation/component/room_header/room_intro_bubble.dart';
import 'package:general/src/features/room/room_strings.dart';
import 'package:general/src/features/room/api.dart';
import 'dart:async';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/animated_media/entro_signal.dart';

import 'package:general/src/features/room/presentation/manager/clear_mode_manager/clear_mode_bloc.dart';
import 'package:general/src/features/room/presentation/manager/clear_mode_manager/clear_mode_state.dart';
import 'package:general/src/features/room/room.dart';
import 'package:general/src/features/room/domain/entities/room_entity.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';

class ForegroundWidget extends StatefulWidget {
  final VoidCallback? giftButtonCallBack;
  final String? specialIdImage;
  final ImageColorEntity? imageColorEntity;
  final bool isAudioRoom;

  const ForegroundWidget({
    super.key,
    this.giftButtonCallBack,
    this.specialIdImage,
    this.imageColorEntity,
    this.isAudioRoom = false,
  });

  static ValueNotifier<bool> openGames = ValueNotifier<bool>(false);

  @override
  State<ForegroundWidget> createState() => _ForegroundWidgetState();
}

class _ForegroundWidgetState extends State<ForegroundWidget>
    with TickerProviderStateMixin {
  EnterRoomSuccesMessageState? _cachedRoomState;
  bool _isAlreadyHandledMismatch = false;
  VoidCallback? _connectionStateListener;

  // Incremented when RoomData.instance.room changes so only the inner Stack
  // rebuilds instead of the full _ForegroundWidgetState build tree.
  late final ValueNotifier<int> _roomRevision;

  @override
  void initState() {
    super.initState();
    _roomRevision = ValueNotifier<int>(0);

    // Listen to UTD Kit connection state changes (replaces the legacy engine's room-state stream)
    _attachConnectionListener(RoomData.instance.utdController);

    // utdController may be set after this widget builds (via addPostFrameCallback
    // in onControllerReady). Listen to the notifier so we can attach the
    // connection listener as soon as the controller becomes available.
    RoomData.instance.utdControllerNotifier.addListener(_onUtdControllerChanged);

    // Check if BLoC already emitted success state before this widget was built
    // (e.g. locked room flow where password was already verified).
    final currentState = di<RoomHandlerBloc>().state;
    if (currentState is EnterRoomSuccesMessageState) {
      _cachedRoomState = currentState;
      // If the engine is already connected, this is a restore from minimize —
      // skip onEnterRoomSuccess to avoid re-triggering enter_room, take_seat,
      // and extra-data API calls.
      final isRestoreFromMinimize =
          (RoomData.instance.utdController?.isConnected ?? false) ||
              (AgoraConfig.isConfigured &&
                  AgoraRoomController.instance.minimized);
      if (isRestoreFromMinimize) {
        _isAlreadyHandledMismatch = true;
      } else {
        _handleConnectionStateChange();
      }
    }

    RoomData.instance.rtmHandler?.updateTickerProvider(this);

    if (AgoraConfig.isConfigured) {
      _agoraConnectionListener = _handleAgoraConnectionChange;
      AgoraRoomController.instance.connectionState
          .addListener(_agoraConnectionListener!);
      _handleAgoraConnectionChange();
    }
  }

  VoidCallback? _agoraConnectionListener;

  void _handleAgoraConnectionChange() {
    if (!AgoraRoomController.instance.isConnected) return;
    if (_cachedRoomState == null || _isAlreadyHandledMismatch) return;
    _isAlreadyHandledMismatch = true;
    loadSecondaryData(
      roomId: RoomData.instance.room.id.toString(),
      userCoins: '${MyDataModel.getInstance().myStore?.coinsNew}',
    );
    onEnterRoomSuccess();
    if (_agoraConnectionListener != null) {
      AgoraRoomController.instance.connectionState
          .removeListener(_agoraConnectionListener!);
      _agoraConnectionListener = null;
    }
  }

  void _onUtdControllerChanged() {
    final controller = RoomData.instance.utdController;
    if (controller != null) {
      _attachConnectionListener(controller);
      _handleConnectionStateChange();
    }
  }

  void _attachConnectionListener(UTDRoomController? controller) {
    if (controller == null || _connectionStateListener != null) return;
    _connectionStateListener = _handleConnectionStateChange;
    controller.connectionState.addListener(_connectionStateListener!);
  }

  void _handleConnectionStateChange() {
    final utdController = RoomData.instance.utdController;
    if (utdController == null) return;

    final isConnected = utdController.isConnected;
    Methods.printLog('UTD connection state changed: isConnected=$isConnected');

    if (_cachedRoomState != null && isConnected && !_isAlreadyHandledMismatch) {
      // With UTD Stream, room identity is managed by the token — no room ID mismatch
      // possible like with the legacy engine. Proceed directly to success handling.
      _isAlreadyHandledMismatch = true;
      loadSecondaryData(
        roomId: RoomData.instance.room.id.toString(),
        userCoins: '${MyDataModel.getInstance().myStore?.coinsNew}',
      );
      onEnterRoomSuccess();

      // Remove listener after successful connection
      if (_connectionStateListener != null) {
        utdController.connectionState.removeListener(_connectionStateListener!);
        _connectionStateListener = null;
      }
    }
  }

  @override
  void dispose() {
    if (_agoraConnectionListener != null) {
      AgoraRoomController.instance.connectionState
          .removeListener(_agoraConnectionListener!);
      _agoraConnectionListener = null;
    }
    _roomRevision.dispose();
    RoomData.instance.utdControllerNotifier.removeListener(_onUtdControllerChanged);
    if (_connectionStateListener != null) {
      RoomData.instance.utdController?.connectionState
          .removeListener(_connectionStateListener!);
      _connectionStateListener = null;
    }
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return MultiBlocListener(
      listeners: [
        BlocListener<RoomHandlerBloc, RoomHandlerStates>(
          bloc: di<RoomHandlerBloc>(),
          listener: (context, state) async {
            if (state is EnterRoomSuccesMessageState) {
              _cachedRoomState = null;
              _cachedRoomState = state;
              _isAlreadyHandledMismatch = false;
              _handleConnectionStateChange();
              _handleAgoraConnectionChange();

              RoomBackground.imgBackground.value =
                  state.room.roomBackground ?? "";
              RoomHive.saveRoom(
                data: {
                  "name": state.room.roomName ?? "",
                  "ownerId": state.room.ownerId,
                  "id": state.room.id,
                  "cover": state.room.roomCover,
                  "roomDescription": state.room.roomDescription,
                  "roomRule": state.room.roomRule,
                  "background": state.room.roomBackground,
                  "mode": state.room.mode,
                  "uid": state.room.uidOwnerRoom,
                  "giftPrice": state.room.giftPrice,
                  "ownerSpecialId": state.room.ownerSpecialId,
                  'ownerIdColors': state.room.ownerImageColor?.color
                },
                id: state.room.id.toString(),
              );

              LockRoomDialog.roomIsLoked = state.room.roomPassStatus ?? false;
              RoomData.instance.isRoomLocked.value =
                  state.room.roomPassStatus ?? false;
              RoomData.instance.room = state.room;
              _roomRevision.value++;

              // Admin membership is seeded from the engine (RoomData.wireRoleSync),
              // not from the app-backend `room.admins` list.
              // What addons hold of the room (a PK in progress) is read now, from the room's data.
              for (final e in roomEnteredSlot.visible()) {
                e.builder(this, context);
              }
            } else if (state is EnterRoomErrorMessageState) {
              di<RoomStateManager>().onRoomExited();

              final navContext = SafeNavigator.context;
              if (navContext == null) return;

              if (state.errorMessage
                  .toString()
                  .contains("The room is locked please enter the password")) {
                context.popRoute();
                di<RoomStateManager>().navigateToRoom(
                  RoomEntryRequest(
                    context: navContext,
                    roomData: RoomEntity(
                      name: RoomData.instance.room.roomName,
                      ownerId: RoomData.instance.room.ownerId,
                      id: RoomData.instance.room.id,
                      roomBackground: RoomData.instance.room.roomCover,
                      passwordStatus: true,
                      mode: RoomData.instance.room.mode,
                      uidOwnerRoom: RoomData.instance.room.uidOwnerRoom,
                    ),
                    isLive: false,
                  ),
                );
              } else {
                // Unmount the room screen (and the UTD kit widget + its
                // connectionState listeners) BEFORE exitRoom disposes the
                // controller. Otherwise the kit/listeners touch a disposed
                // ValueNotifier<UTDConnectionState> → the red "used after
                // disposed" crash on a denied entry.
                Navigator.of(navContext).popUntil(
                    (route) => route.settings.name == Routes.layout);
                await di<RoomStateManager>().exitRoomBounded(
                  navContext,
                  callback: () async {
                    await Future.delayed(const Duration(milliseconds: 300));

                    final dialogContext = SafeNavigator.context;
                    if (dialogContext == null) return;
                    AppDialog.open(context: dialogContext, builder: (_) {
                        return AppDialog.animated(
                          titleColor: PinnedColors.textPrimary,
                          descriptionColor: PinnedColors.secondaryText,
                          color: PinnedColors.gold,
                          title: RoomStrings.unExpectedError.tr(),
                          description: state.errorMessage,
                          needPopScope: true,
                          conText: RoomStrings.exit.tr(),
                          isHideConfirm: false,
                          isUpdateDialog: false,
                          onTap: () {
                            SafeNavigator.pop();
                          },
                        );
                      });
                  },
                );
              }
            }
          },
        ),
        BlocListener<ClearModeBloc, ClearModeState>(
          bloc: di<ClearModeBloc>(),
          listener: (context, state) {
            if (state is ClearModeLoadingState) {
              AppToast.show(context, '', tone: AppToastTone.success, loading: true);
            } else if (state is ClearModeSuccessState) {
              AppToast.success(context, StringManager.success.tr());
              di<FetchUserDataBloc>()
                  .add(const FetchMyDataEvent(isLoading: false));
            } else if (state is ClearModeErrorState) {
              AppToast.error(context, state.message);
            }
          },
        ),
      ],
      child: ValueListenableBuilder<int>(
        valueListenable: _roomRevision,
        builder: (context, _, __) => Stack(
          children: [
            if (widget.isAudioRoom &&
                RoomData.instance.utdController != null) ...[
              ValueListenableBuilder<UTDRoomMode>(
                valueListenable:
                    RoomData.instance.utdController!.currentMode,
                builder: (context, mode, _) {
                  final rows =
                      RoomData.cpGridRowsForMode(mode.id);
                  if (rows == null) return const SizedBox();
                  final seatSize = mode.computeSeatSize(
                      MediaQuery.of(context).size.width);
                  // what features draw over the seats (the couples' hearts)
                  final grid = RoomSeatGrid(rows: rows, seatSize: seatSize);
                  return Positioned.fill(
                    child: Stack(
                      clipBehavior: Clip.none,
                      children: [
                        for (final d in roomSeatDecorations.visible())
                          d.builder(context, grid),
                      ],
                    ),
                  );
                },
              ),
            ],
            // The layers addons put over the room (the PK's team animations and its listener).
            for (final e in roomForegroundSlot.visible()) ...e.builder(context, this),
            // The room's intro for ten seconds, hung above the room rank (the header's anchor) and drawn over the seats.
            if (widget.isAudioRoom)
              Positioned(
                left: 0,
                top: 0,
                child: RoomIntroBubble(
                  key: ValueKey('room_intro_${RoomData.instance.room.id}'),
                  text: roomIntroText(RoomData.instance.roomDataUpdates['room_description'], RoomData.instance.room.roomDescription),
                ),
              ),
            Positioned(
              bottom: 65.h,
              right:
                  Directionality.of(context) == TextDirection.rtl ? null : 5.w,
              left:
                  Directionality.of(context) == TextDirection.rtl ? 5.w : null,
              child: Column(
                mainAxisAlignment: MainAxisAlignment.end,
                children: [
                  // Round buttons other features put in the room's side column
                  // (games...). Each decides for itself whether to show.
                  for (final tool in roomTools.visible().where(
                      (t) => t.placement == RoomToolPlacement.bar))
                    Column(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        tool.builder(
                          context,
                          RoomSceneContext(
                            roomId: RoomData.instance.room.id.toString(),
                            ownerId: RoomData.instance.room.ownerId.toString(),
                            isHost: RoomData.instance.room.ownerId.toString() ==
                                MyDataModel.getInstance().id.toString(),
                          ),
                        ),
                        AppSpace.lg.hBox,
                      ],
                    ),

                  // Floating bubbles other features put in the side column (the
                  // lucky boxes in play).
                  for (final tool in roomTools
                      .visible()
                      .where((t) => t.placement == RoomToolPlacement.floating))
                    tool.builder(
                      context,
                      RoomSceneContext(
                        roomId: '${RoomData.instance.room.id}',
                        ownerId: RoomData.instance.room.ownerId.toString(),
                        isHost: RoomData.instance.room.ownerId.toString() ==
                            MyDataModel.getInstance().id.toString(),
                      ),
                    ),
                ],
              ),
            ),
            for (final overlay in roomOverlays.visible())
              overlay.builder(
                context,
                RoomSceneContext(
                  roomId: RoomData.instance.room.id.toString(),
                  ownerId: RoomData.instance.room.ownerId.toString(),
                  isHost: RoomData.instance.room.ownerId.toString() ==
                      MyDataModel.getInstance().id.toString(),
                ),
              ),
            ValueListenableBuilder<Map<String, dynamic>?>(
              valueListenable: EntroSignal.showEntro,
              builder: (context, data, _) {
                if (data != null &&
                    data['wappelImage'] != null &&
                    data['wappelImage'] != "") {
                  return Positioned(
                    bottom: 300.h,
                    child: RepaintBoundary(
                      child: ShowEntroWidget(
                        // New entrance = new State, so initState starts its
                        // animation even when the signal swaps value-to-value.
                        key: ObjectKey(data),
                        userIntroData: data,
                      ),
                    ),
                  );
                } else {
                  return const SizedBox();
                }
              },
            ),
          ],
        ),
      ),
    );
  }
}
