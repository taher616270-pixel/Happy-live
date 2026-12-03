import 'package:general/src/components/utd_stream/early_stream_token.dart';
import 'package:general/src/components/utd_stream/join_timeline.dart';
import 'package:general/src/components/utd_stream/stream_composer_gate.dart';
import 'package:general/src/features/live/presentation/live_opening.dart';
import 'package:general/src/features/live/presentation/widgets/live_opening_cover.dart';
import 'package:general/src/components/utd_stream/room_hive.dart' show RoomHive;
import 'package:general/src/features/live/live_routes.dart';
import 'package:general/src/features/live/presentation/live_ban_notice.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/components/person_look/user_look.dart';
import 'package:general/src/core/ui/app_toast.dart';
import 'package:general/src/components/word_filter/word_filter.dart';
import 'package:general/src/features/live/live_strings.dart';
import 'package:general/src/features/live/engine/live_engine_session.dart';
import 'dart:async';
import 'dart:io';

import 'package:general/src/core/index.dart';
import 'package:general/src/features/live/presentation/widgets/live_ended_dialog.dart';
import 'package:general/src/features/live/presentation/widgets/live_banned_dialog.dart';
import 'package:general/src/features/live/presentation/component/messages/live_tabbed_messages_view.dart';
import 'package:general/src/features/live/presentation/live_room_data.dart';
import 'package:general/src/features/live/presentation/widgets/live_controls_bar.dart';
import 'package:general/src/features/live/presentation/widgets/live_foreground_widget.dart';
import 'package:general/src/features/live/presentation/widgets/live_intro_overlay.dart';
import 'package:general/src/features/live/presentation/widgets/live_room_header.dart';
import 'package:general/src/features/live/api.dart';
import 'package:general/src/features/live/presentation/taps/live_taps_controller.dart';
import 'package:general/src/features/live/presentation/taps/live_tap_hearts_overlay.dart';
import 'package:general/src/features/live/engine/live_exit_ui.dart';
import 'package:general/src/features/live/presentation/widgets/live_end_confirm_dialog.dart';
import 'package:general/src/features/live/engine/stream_config.dart';
import 'package:general/src/features/live/engine/stream_bearer_refresher.dart';
import 'package:general/src/features/live/engine/stream_token_service.dart';
import 'package:general/src/features/live/engine/live_token_asker.dart';
import 'package:utd_live_room_kit/utd_live_room_kit.dart' as live;
import 'package:general/src/features/live/engine/live_handler/live_handler_bloc.dart';
import 'package:general/src/features/live/engine/live_handler/live_handler_events.dart';
import 'package:general/src/features/live/engine/live_handler/live_handler_states.dart';
import 'package:general/src/features/live/data/live_room_api.dart';
import 'package:general/src/features/live/engine/live_user_profile.dart';

/// Hosts the video live room ([live.UTDLiveRoom]).
///
/// Mirrors the audio [RoomScreen]'s controller wiring (navigatorKey,
/// minimize.configure(enableOSPip), onForceExit / onConnectError → exitRoom +
/// popUntil) but for the live kit. The live kit is imported with an `as live`
/// prefix because the audio kit is exported app-wide (`room.dart`) and both
/// export same-named symbols.
class LiveRoomScreen extends StatefulWidget {
  final MyDataModel userModel;
  final String roomId;
  final String ownerId;
  final bool isHost;
  final bool isLocked;

  const LiveRoomScreen({
    super.key,
    required this.userModel,
    required this.roomId,
    required this.ownerId,
    required this.isHost,
    this.isLocked = false,
  });

  @override
  State<LiveRoomScreen> createState() => _LiveRoomScreenState();
}

class _LiveRoomScreenState extends State<LiveRoomScreen>
    with WidgetsBindingObserver {
  /// The host identity (room owner) — drives the full-bleed host tile and the
  /// host-video-only mini-overlay / PiP.
  String get _hostId =>
      (widget.ownerId.isNotEmpty && widget.ownerId != '0')
          ? widget.ownerId
          : (LiveRoomData.instance.roomOrNull?.ownerId?.toString() ?? '');

  /// The live controller to hand back to the kit, or null to force a fresh one.
  ///
  /// Reuse is ONLY for coming back to the same room (restore from minimize /
  /// PiP). A disposed controller is non-null but not connected, and the kit
  /// reuses any non-null controller — connect() then touches a disposed
  /// ValueNotifier and crashes red. A controller connected to a DIFFERENT room
  /// is worse: the kit skips connect() altogether and the user stares at the
  /// stream they just left.
  live.UTDRoomController? get _reusableController {
    final controller = LiveRoomData.instance.liveController;
    if (controller == null || !controller.isConnected) return null;
    return controller.engineRoomName == widget.roomId ? controller : null;
  }

  /// Whether the HOST is currently backgrounded mid-broadcast (went to
  /// WhatsApp etc.) — used to pair the away/back system messages and the
  /// camera-off safety state.
  bool _hostAway = false;

  /// Camera state at the moment the host stepped out — restored on return so
  /// a host who had the camera OFF doesn't get it forced back on.
  bool _cameraWasOnBeforeAway = false;

  /// Guards the UTD Stream "service unavailable" notice so it is shown only
  /// once even if onConnectError fires repeatedly during connect/token retries.
  bool _streamNoticeShown = false;

  /// The tapped card's data, drawn over the stream until it is connected (null: not opened from a card).
  late final LiveOpeningCard? _card;

  /// Whether the card's cover is up, and the stages of the connection (see [LiveOpeningGate]).
  late final LiveOpeningGate _gate;

  /// The kit's token provider: our server is the only source of the stream's token (see [LiveTokenAsker]).
  late final LiveTokenAsker _tokens = LiveTokenAsker(
    streamId: widget.roomId,
    onBanned: () {
      // Claim the one-shot "service unavailable" notice so nothing can contradict the ban message.
      _streamNoticeShown = true;
      return showLiveBannedDialog(
        popUntilRoutes: const [LiveRoutes.livesPage, Routes.layout],
      );
    },
    // The controller is nulled on exit.
    isStreamOpen: () => LiveRoomData.instance.liveController != null,
    // The bearer inside this response dies after 60 minutes and the kit adopts
    // it exactly once, so past that mark every stage / mic / ban / role call
    // from this broadcast 401s in silence. Renew it for as long as the stream lives.
    onToken: (data) => StreamBearerRefresher.instance.start(
      userToken: (data['user_token'] ?? '') as String,
      fetch: () => StreamTokenService.fetch(streamId: widget.roomId),
      adopt: (fresh) => LiveRoomData.instance.liveController
          ?.adoptTokenResponse(live.UTDTokenResponse.fromJson(fresh)),
      // Alive means the SESSION still exists, not that the socket is up
      // this instant — see the audio room for why.
      isAlive: () => LiveRoomData.instance.liveController != null,
    ),
  );

  /// Host stepping out of the app mid-broadcast: tell the room (system chat
  /// line) and switch the camera off — viewers see the camera-closed tile
  /// instead of a frozen frame — then announce the return and switch the
  /// camera back on. Safety + transparency per owner spec.
  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    final controller = LiveRoomData.instance.liveController;
    if (controller == null) return;
    final isHost =
        widget.isHost || MyDataModel.getInstance().id.toString() == _hostId;
    // Only mid-broadcast (the pre-live composer or a viewer doesn't announce).
    if (!isHost || controller.mediaController.liveStartedAt.value == null) {
      return;
    }

    final me = MyDataModel.getInstance();
    final userData = {
      "img": me.profile?.image ?? "",
      "senderId": me.id?.toString() ?? "",
      "senderName": me.name ?? "",
      'type': 'message',
    };

    if (state == AppLifecycleState.paused && !_hostAway) {
      _hostAway = true;
      _cameraWasOnBeforeAway =
          controller.mediaController.isCameraEnabled.value;
      LiveRoomData.instance.chatController
          ?.sendMessage("${me.name ?? ''} hostAwayLive", userData: userData);
      if (_cameraWasOnBeforeAway) {
        controller.mediaController.setCameraEnabled(false);
      }
    } else if (state == AppLifecycleState.resumed && _hostAway) {
      _hostAway = false;
      LiveRoomData.instance.chatController
          ?.sendMessage("${me.name ?? ''} hostBackLive", userData: userData);
      // Restore, don't force: only reopen the camera if it was on when the
      // host stepped out (owner report 2026-06-11).
      if (_cameraWasOnBeforeAway) {
        controller.mediaController.setCameraEnabled(true);
      }
    }
  }

  /// Pop back to wherever the user came from once the room is torn down:
  /// the lives page if the live was opened from it, else the layout/home.
  /// exitRoom() only tears down state — it never navigates — so the screen
  /// pops itself.
  void _popToLayout() {
    final popCtx = navKey.currentContext;
    if (popCtx != null) {
      Navigator.popUntil(
        popCtx,
        (route) =>
            route.settings.name == LiveRoutes.livesPage ||
            route.settings.name == Routes.layout,
      );
    }
  }

  Future<void> _showExitDialog() async {
    final dialogCtx = navKey.currentState?.context ?? context;
    // The host ends the stream via an explicit confirmation dialog; viewers
    // get the exit side-panel (other live streams + exit action) — ExitPanel
    // hides the audio-only minimize action inside a live room and runs the
    // full exit flow itself.
    final isHost = widget.isHost ||
        MyDataModel.getInstance().id.toString() == _hostId;
    if (isHost) return showEndLiveConfirmDialog(dialogCtx);
    // THIS screen's context, not the navigator's: the panel's "minimize" is run
    // against the context it was opened with, and the kit records that
    // context's route as the one to push back. `navKey.currentState.context` is
    // the Navigator itself — `ModalRoute.of` on it is null, so the minimized
    // live had no way home (2026-09-21 report).
    return LiveExitUi.show(context);
  }

  Future<void> _forceExit() async {
    final ctx = navKey.currentContext;
    if (ctx == null) return;
    AppToast.error(ctx, StringManager.unableToConnect.tr());
    await Places.call('room.exit', {'context': ctx});
    _popToLayout();
  }

  /// Pre-live close (the composer's X): tear down and leave without the toast
  /// or the exit side-panel — the host never actually went live.
  Future<void> _forceExitSilently() async {
    final ctx = navKey.currentContext;
    if (ctx == null) return;
    await Places.call('room.exit', {'context': ctx});
    _popToLayout();
  }

  void _enterRoom() {
    // Skip the duplicate dispatch when RoomStateManager already dispatched
    // enter_room at tap time (pre-push). Re-dispatch only if that request
    // already failed, so the error reaches this screen's listeners.
    final dispatchedAtTap = LiveEngineSession.instance.takeEnterRoomDispatchedAtTap();
    if (dispatchedAtTap &&
        di<LiveHandlerBloc>().state is! EnterLiveErrorMessageState) {
      return;
    }
    di<LiveHandlerBloc>().add(
      EnterLiveEvent(
        context,
        streamId: widget.roomId,
      ),
    );
  }

  @override
  void initState() {
    WidgetsBinding.instance.addObserver(this);
    _card = LiveOpening.take(widget.roomId);
    _gate = LiveOpeningGate(covered: _card != null && _reusableController == null, myId: widget.userModel.id.toString());
    // A connected live with no screen and no mini-window is the failure this
    // counts: see [RoomMinimizer.anyRoomScreenMounted].
    LiveEngineSession.instance.screenMounted();
    // The "please wait" toast of the tap has done its job once the stream screen is up.
    WidgetsBinding.instance.addPostFrameCallback((_) => AppToast.dismissLoading());
    _enterRoom();
    super.initState();
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    // The entry ended before the screen asked for the token it had been started for: forget it.
    if (!_tokens.asked) EarlyStreamToken.discard(widget.roomId);
    _gate.dispose();
    LiveEngineSession.instance.screenUnmounted();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => AppScene(screen: true, child: _buildLive(context));

  Widget _buildLive(BuildContext context) {
    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (didPop, _) {
        if (didPop) return;
        _showExitDialog();
      },
      child: Stack(
        fit: StackFit.expand,
        children: [
      live.UTDLiveRoom(
        // UTD Stream project id (a public identifier). The kit (4.0) holds no
        // app key and mints nothing: the token comes from tokenProvider below.
        // Server-driven via /config/settings; the build-time default is only the
        // cold-start fallback (test-overridable via dart-define).
        appId: StreamConfig.effectiveAppId,
        // Null forces a fresh controller per entry — see [_reusableController]
        // for the only two ways a leftover one is allowed back in.
        controller: _reusableController,
        // The only source of the token: our server (POST live/streams/{id}/token)
        // verifies the user, decides the role from the stream's row and signs the
        // engine mint with the server secret. The kit asks it for the first token,
        // for every redial after a drop (`request.rejoin`) and for every renewal;
        // a failure here is the join's error (there is no fallback mint).
        tokenProvider: _tokens.call,
        userId: widget.userModel.id.toString(),
        userName: widget.userModel.name ?? widget.userModel.id.toString(),
        roomId: widget.roomId,
        roomOwnerId: _hostId,
        // Admins aren't known until the enter-room response sets `room`, which
        // happens after this build. Seed what we have, and give the kit an
        // async resolver so the TOKEN step waits for the backend admin list —
        // an admin must join with an `admin` token (the engine enforces
        // token-baked permissions; post-connect seeding doesn't grant them).
        adminIds:
            (LiveRoomData.instance.roomOrNull?.admins ?? const <String>[])
                .map((e) => e.toString())
                .toSet(),
        adminIdsResolver: () async =>
            (await LiveRoomData.instance.adminsWhenLoaded)
                .map((e) => e.toString())
                .toSet(),
        // Sync probe at token time: enter_room fires at TAP (pre-push), so
        // its response often lands during the route transition — then the
        // join uses an `admin` token directly, no upgrade round-trip.
        adminIdsNow: () =>
            (LiveRoomData.instance.roomOrNull?.admins ?? const <String>[])
                .map((e) => e.toString())
                .toSet(),
        onControllerReady: (controller) {
          // Server-driven engine host (utd_stream_host from /config/settings):
          // re-point the kit BEFORE it connects when the backend project runs
          // on a non-default engine (e.g. the shared test engine). The in-room
          // ops move to that host (tokens come from our server). Empty = kit defaults.
          final streamHost = StreamConfig.host;
          if (streamHost != null && streamHost.isNotEmpty) {
            controller.initApi(
              engineBaseUrl: streamHost,
              appId: StreamConfig.effectiveAppId,
            );
          }
          controller.navigatorKey = navKey;
          _gate.watch(
            isConnected: () => controller.isConnected,
            connection: controller.connectionState,
            speakers: controller.activeSpeakers,
          );
          // In-app minimize → a draggable floating mini-window showing the host's
          // live video (PiP-style) while the broadcast stays connected. OS-level
          // PiP stays off; the in-app overlay is the picture-in-picture surface.
          // `onClose` is also the kit→app teardown callback used by the ban /
          // force-exit / live-ended funnels (not just the mini-window's leave).
          controller.minimize.configure(
            live.UTDMinimizeConfig(
              enableOSPip: false,
              hostIdentity: _hostId,
              showHostVideoInMini: true,
              roomImage: EndPoints.getImage(
                LiveRoomData.instance.roomOrNull?.cover,
              ),
              onClose: () {
                final c = navKey.currentContext;
                if (c != null) Places.call('room.exit', {'context': c});
              },
            ),
          );
          LiveRoomData.instance.liveController = controller;
          controller.chatController.canSendChat = streamComposerGate(
            controller.chatController.canSendChat,
            controller.chatBanned,
          );
          // Per-stage guest gift counters (المسّات) follow seat occupancy.
          LiveRoomData.instance.watchGuestSeats(controller);
          controller.onForceExit = _forceExit;
          // A kick says its minutes, a ban says it is a ban. The kit sets its own onBanned while its widget builds, so ours goes in after.
          WidgetsBinding.instance.addPostFrameCallback((_) => LiveBanNotice.install(controller));
          // The host ended the stream. Assigned (not `??=`) so it wins over
          // the kit's built-in live-ended dialog: ours carries the app copy,
          // the app theme, and the single RoomStateManager teardown path.
          controller.onLiveEnded = () => unawaited(
                showLiveEndedDialog(
                  popUntilRoutes: const [LiveRoutes.livesPage, Routes.layout],
                ),
              );
        },
        onConnectError: (error, stackTrace) async {
          // The ban was answered by the app's own dialog (UTDTokenDeniedException is final): the stream is going home, nothing to show.
          if (error is live.UTDTokenDeniedException) return;
          // Room/live ENTRY is NOT tied to UTD Stream: the enter_room REST has
          // already succeeded, so the user STAYS in the room. UTD Stream only
          // powers audio/video and realtime broadcast — those won't work
          // without it, which is acceptable. Browsing and gift/lucky-gift
          // sending (app REST) keep working. The kit's reconnection force-exit
          // timer only ARMS after a SUCCESSFUL connect, so when connect never
          // succeeds, staying here will NOT auto-exit later. Show a small
          // non-blocking notice ONCE — do NOT _forceExit / exitRoom / pop.
          _gate.failed();
          if (_streamNoticeShown) return;
          _streamNoticeShown = true;
          final ctx = navKey.currentContext;
          if (ctx == null) return;
          AppToast.success(ctx, LiveStrings.liveServiceUnavailable.tr());
        },
        config: live.UTDLiveRoomConfig(
          // Brand the kit's built-in chrome (Go Live button, accents, links)
          // with the app theme instead of the kit's default purple.
          // NOT const: AppRole.gold is set per app flavor at runtime.
          theme: live.UTDRoomTheme(primary: AppRole.gold),
          // Guest tile footer: the guest's name (tap → profile) + the gift
          // value they received during THIS stage stint (resets on leave).
          guestTileFooterBuilder: (ctx, identity) =>
              _GuestTileFooter(identity: identity),
          // The app renders its own TikTok-style pre-live composer.
          showGoLiveButton: false,
          // TikTok-style tap-hearts: taps on the empty stage area.
          onStageTap: () => LiveTapsController.instance.onLocalTap(),
          // The camera processor (beauty & filters of the live_beauty addon) and the
          // PK configuration (live_pk) come from the places this feature offers
          // (api.dart): without the addon there is no processor and the kit has no
          // PK at all - no split screen, no score bar, no invite dialogs.
          buildVideoProcessor: _videoProcessorFactory(),
          pkConfig: _pkConfig(),
          // Documented exception: the vendored utd_live_room_kit only ships two
          // string sets (.ar()/.en()) — there is no .tr()/.ur()/.hi()/.id() to
          // select. Every non-Arabic speaker gets the kit's English UI text
          // until the package itself grows more locales.
          strings: AppLanguage.code == 'ar'
              ? live.UTDRoomStrings.ar()
              : live.UTDRoomStrings.en(),
          userInRoomAttributes: {
            'fr': widget.userModel.extras.text('frame') ?? '',
            'avatar': EndPoints.getImage(widget.userModel.profile?.image),
            'frt': widget.userModel.extras.text('frame_type') ?? '',
            'name_color_name': UserLook.of(widget.userModel.extras).nameColor,
          },
          // Live-room's own chrome. For the HOST before "Go Live" the screen is
          // a clean TikTok-style composer: camera + title field + beauty/flip
          // only — no chat, no gifts, no room chrome. Everything appears the
          // moment the broadcast starts.
          headerWidget: _HostPreLiveGate(
            isHost: widget.isHost,
            builder: (preLive) => preLive
                ? _PreLiveHeader(onClose: _forceExitSilently)
                : const LiveRoomHeader(),
          ),
          controlsBarWidget: _HostPreLiveGate(
            isHost: widget.isHost,
            builder: (preLive) =>
                preLive ? const _PreLiveBar() : const LiveControlsBar(),
          ),
          // Live-room's own tabbed in-room chat list (All / Chat / Games / Gift),
          // forked from the audio room and bound to the live chat channel.
          messagesWidget: _HostPreLiveGate(
            isHost: widget.isHost,
            builder: (preLive) => preLive
                ? const SizedBox.shrink()
                : const LiveTabbedMessagesView(),
          ),
          // Live-only overlay (gift / lucky-gift / entry / super-boom + side
          // column). Drives entry + RTM off the live controller's connection.
          // Pre-live it stays MOUNTED (Offstage) — its listeners capture the
          // enter-room response — while the title composer renders on top.
          foregroundWidget: _HostPreLiveGate(
            isHost: widget.isHost,
            builder: (preLive) {
              final foreground = LiveForegroundWidget(
                roomId: widget.roomId,
                userId: widget.userModel.id.toString(),
                isHost: widget.isHost,
                // Lucky-box gift trigger uses the same on-stage recipients
                // (host + live guests) as the bottom-bar gift button.
              );
              if (!preLive) {
                // Tap-hearts float ABOVE the chrome but never block touches.
                return Stack(
                  children: [
                    foreground,
                    // the broadcast's intro: over the chat under the rank chip, out of the header's flow
                    const LiveIntroOverlay(),
                    const LiveTapHeartsOverlay(),
                  ],
                );
              }
              return Stack(
                children: [
                  Offstage(child: foreground),
                  PreLiveTitleComposer(roomId: widget.roomId),
                ],
              );
            },
          ),
        ),
      ),
          // The card's own cover, name and host until the stream is connected.
          if (_card != null)
            ValueListenableBuilder<bool>(
              valueListenable: _gate.opening,
              builder: (context, opening, _) => opening
                  ? LiveOpeningCover(card: _card, onBack: _forceExitSilently)
                  : const SizedBox.shrink(),
            ),
        ],
      ),
    );
  }
}

/// Bottom overlay on each guest tile: the guest's name (tapping it opens
/// their in-room profile) and the gift value (المسّات) they received during
/// this stage stint — resets when they leave the stage (see
/// [LiveRoomData.watchGuestSeats]).
class _GuestTileFooter extends StatelessWidget {
  final String identity;

  const _GuestTileFooter({required this.identity});

  /// The guest's name, or a visible placeholder.
  ///
  /// It used to scan `c.participants` only, and render NOTHING when that came
  /// back empty — which on a late-joining device it always did for a guest who
  /// was already on stage (see [LiveRoomData.participantsOf]). An absent name
  /// turned into an absent row, so the tile looked designed that way instead of
  /// broken. The row now always renders: the real name when the room knows it,
  /// the generic label when it does not.
  String _nameOf(live.UTDRoomController? c) {
    for (final p in LiveRoomData.participantsOf(c)) {
      if (p.id == identity && p.name.trim().isNotEmpty) return p.name;
    }
    return StringManager.user.tr();
  }

  @override
  Widget build(BuildContext context) {
    final controller = LiveRoomData.instance.liveController;
    final name = _nameOf(controller);
    return GestureDetector(
      onTap: () {
        final room = LiveRoomData.instance.roomOrNull;
        if (room == null) return;
        showAppBottomSheet(navKey.currentState?.context ?? context, bare: true, child: LiveUserProfilePort.current.profile(userId: identity, roomData: room),
        );
      },
      child: Container(
        padding: EdgeInsets.symmetric(horizontal: AppSpace.sm.w, vertical: AppSpace.xs.h),
        decoration: BoxDecoration(
          borderRadius: const BorderRadius.vertical(bottom: Radius.circular(AppRadius.md)),
          gradient: LinearGradient(
            begin: Alignment.topCenter,
            end: Alignment.bottomCenter,
            colors: [Colors.transparent, AppRole.shadow(0.87)],
          ),
        ),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              name,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: AppText.caption(context, color: AppRole.onDark),
            ),
            ValueListenableBuilder<Map<String, int>>(
              valueListenable: LiveRoomData.instance.guestStageTouches,
              builder: (_, touches, __) => Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Icon(Icons.favorite, color: AppRole.signal, size: 10.sp),
                  AppSpace.xs.wBox,
                  Text(
                    '${touches[identity] ?? 0}',
                    style: AppText.caption(context, color: AppRole.onDark),
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// Chooses between the host's pre-live composer UI and the full live chrome.
///
/// Pre-live = the local user is the HOST and the broadcast hasn't started
/// ([UTDMediaController.liveStartedAt] still null). Audience members always get
/// the full chrome (their liveStartedAt never flips — it is host-local state).
class _HostPreLiveGate extends StatelessWidget {
  final bool isHost;
  final Widget Function(bool preLive) builder;

  const _HostPreLiveGate({required this.isHost, required this.builder});

  @override
  Widget build(BuildContext context) {
    if (!isHost) return builder(false);
    return ValueListenableBuilder<live.UTDRoomController?>(
      valueListenable: LiveRoomData.instance.liveControllerNotifier,
      builder: (_, controller, __) {
        if (controller == null) return builder(true);
        return ValueListenableBuilder<DateTime?>(
          valueListenable: controller.mediaController.liveStartedAt,
          builder: (_, startedAt, __) => builder(startedAt == null),
        );
      },
    );
  }
}

/// Pre-live header: just a close (X) on the start edge.
class _PreLiveHeader extends StatelessWidget {
  final Future<void> Function() onClose;

  const _PreLiveHeader({required this.onClose});

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: context.paddingSymmetric(horizontal: AppSpace.md, vertical: AppSpace.sm),
      child: Row(
        children: [
          GestureDetector(
            onTap: () => onClose(),
            child: CircleAvatar(
              radius: 18.r,
              backgroundColor: AppRole.shadow(0.35),
              child: Icon(Icons.close, color: AppRole.onDark, size: 22.sp),
            ),
          ),
        ],
      ),
    );
  }
}

/// Pre-live bottom bar — empty: the TikTok-style composer
/// ([PreLiveTitleComposer]) renders the tools row, title card and the wide
/// start button itself in the foreground layer.
class _PreLiveBar extends StatelessWidget {
  const _PreLiveBar();

  @override
  Widget build(BuildContext context) => const SizedBox.shrink();
}

/// TikTok-style pre-live tool: plain white icon over the camera with a small
/// label underneath (no circle chip).
class _PreLiveTool extends StatelessWidget {
  final IconData icon;
  final String label;
  final VoidCallback onTap;

  const _PreLiveTool({
    required this.icon,
    required this.label,
    required this.onTap,
  });

  @override
  Widget build(BuildContext context) {
    return GestureDetector(
      onTap: onTap,
      behavior: HitTestBehavior.opaque,
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(icon, color: AppRole.onDark, size: 28.sp, shadows: [
            Shadow(color: AppRole.shadow(0.54), blurRadius: 6),
          ]),
          AppSpace.sm.hBox,
          Text(
            label,
            style: AppText.caption(context, color: AppRole.onDark),
          ),
        ],
      ),
    );
  }
}

/// The pre-live title field. Sits above the kit's "Go Live" button; when the
/// host starts the broadcast with an edited title, it is saved to the backing
/// room (fire-and-forget rooms/{owner}/edit, same call the room settings use).
@visibleForTesting
class PreLiveTitleComposer extends StatefulWidget {
  final String roomId;

  const PreLiveTitleComposer({required this.roomId});

  @override
  State<PreLiveTitleComposer> createState() => PreLiveTitleComposerState();
}

class PreLiveTitleComposerState extends State<PreLiveTitleComposer> {
  late final TextEditingController _title;

  /// Broadcast intro (المقدمة) — prefilled from the backing room, edited via
  /// the المقدمة tool, persisted to the room at go-live.
  String _intro = '';

  /// Broadcast cover picked in THIS composer session (the live's own image,
  /// independent of the host's profile picture). Uploaded at go-live.
  File? _pickedCover;

  /// What the composer filled from the room by itself: a room that lands later replaces a field only while it still holds this, so the host's own typing is never overwritten.
  String _autoTitle = '';
  String _autoIntro = '';
  bool _hasSavedTitle = false;

  final ImagePicker _picker = ImagePicker();
  live.UTDRoomController? _attached;
  VoidCallback? _startListener;

  @override
  void initState() {
    super.initState();
    // The host's last live title — intentionally separate from the audio
    // room's name (the backing live room is created silently with a default
    // title, so the host's own wording must survive locally).
    final savedTitle = HiveManager().getData<String>(
        RoomHive.prefsBox, RoomHive.lastLiveTitleKey);
    _hasSavedTitle = savedTitle?.trim().isNotEmpty ?? false;
    _autoTitle = LiveEngineSession.instance.roomOrNull?.title ?? '';
    _autoIntro = LiveEngineSession.instance.roomOrNull?.intro ?? '';
    _title = TextEditingController(
      text: _hasSavedTitle ? savedTitle! : _autoTitle,
    );
    _intro = _autoIntro;
    LiveEngineSession.instance.roomChanges.addListener(_onRoomLanded);
    LiveRoomData.instance.liveControllerNotifier.addListener(_attach);
    _attach();
  }

  void _onRoomLanded() {
    final room = LiveEngineSession.instance.roomOrNull;
    if (room == null || !mounted) return;
    final title = room.title ?? '';
    final intro = room.intro ?? '';
    setState(() {
      if (!_hasSavedTitle && _title.text == _autoTitle) _title.text = title;
      if (_intro == _autoIntro) _intro = intro;
      _autoTitle = title;
      _autoIntro = intro;
    });
  }

  void _attach() {
    final c = LiveRoomData.instance.liveController;
    if (c == null || _attached == c) return;
    if (_startListener != null) {
      _attached?.mediaController.liveStartedAt.removeListener(_startListener!);
    }
    _attached = c;
    _startListener = _onLiveStarted;
    c.mediaController.liveStartedAt.addListener(_startListener!);
  }

  void _onLiveStarted() {
    if (_attached?.mediaController.liveStartedAt.value == null) return;
    final title = _title.text.trim();
    if (title.isNotEmpty) {
      // Remember the host's wording for the next broadcast.
      HiveManager().saveData(
          RoomHive.prefsBox, RoomHive.lastLiveTitleKey, title);
    }
    final room = LiveEngineSession.instance.roomOrNull;
    final intro = _intro.trim();
    final titleChanged =
        title.isNotEmpty && title != (room?.title ?? '').trim();
    final introChanged = intro != (room?.intro ?? '').trim();
    if (!titleChanged && !introChanged && _pickedCover == null) return;
    // Same wire shape as the settings editor (PATCH live/streams/{id}): one call
    // carries the title, intro and the broadcast's own cover image.
    di<LiveRoomApi>().updateBroadcast(
      streamId: widget.roomId,
      title: titleChanged ? title : null,
      intro: introChanged ? intro : null,
      cover: _pickedCover,
    ).then((result) => result.fold((failure) {
          // The server refuses a title or intro with a forbidden word (422,
          // `common.banned_word`): show its message, in the user's language.
          if (WordFilter.isServerRejection(failure) && mounted) {
            AppToast.show(
              context,
              NetworkExceptions.getErrorMessage(failure),
              tone: AppToastTone.danger,
            );
          }
        }, (_) {}));
  }

  Future<void> _pickCover() async {
    final file = await Methods.pickImageSafely(
      _picker,
      source: ImageSource.gallery,
      imageQuality: 85,
    );
    if (file == null || !mounted) return;
    setState(() => _pickedCover = File(file.path));
  }

  void _editIntro() {
    final controller = TextEditingController(text: _intro);
    AppDialog.open<void>(
      context: context,
      builder: (dialogCtx) => Dialog(
        backgroundColor: AppRole.surface,
        shape:
            RoundedRectangleBorder(borderRadius: BorderRadius.circular(AppRadius.lg.r)),
        child: Padding(
          padding: EdgeInsets.all(AppSpace.lg.w),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Text(
                LiveStrings.introDialogTitle.tr(),
                style: context.bodyLarge.w700.colorExt(AppRole.textPrimary),
                textAlign: TextAlign.center,
              ),
              AppSpace.md.hBox,
              AppTextField(
                controller: controller,
                hint: LiveStrings.introHint.tr(),
                maxLines: 4,
                maxLength: 150,
                autofocus: true,
              ),
              AppSpace.md.hBox,
              Row(
                children: [
                  Expanded(
                    child: AppButton(
                      label: StringManager.cancel.tr(),
                      variant: AppButtonVariant.secondary,
                      size: AppButtonSize.sm,
                      onPressed: () => Navigator.pop(dialogCtx),
                    ),
                  ),
                  AppSpace.md.wBox,
                  Expanded(
                    child: AppButton(
                      label: StringManager.save.tr(),
                      size: AppButtonSize.sm,
                      onPressed: () {
                        if (!WordFilter.allows(controller.text.trim())) return;
                        setState(() => _intro = controller.text.trim());
                        Navigator.pop(dialogCtx);
                      },
                    ),
                  ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }

  @override
  void dispose() {
    LiveEngineSession.instance.roomChanges.removeListener(_onRoomLanded);
    LiveRoomData.instance.liveControllerNotifier.removeListener(_attach);
    if (_startListener != null) {
      _attached?.mediaController.liveStartedAt.removeListener(_startListener!);
    }
    _title.dispose();
    super.dispose();
  }

  /// The broadcast's current cover thumbnail inside the title card: the image
  /// picked now, else the room's saved cover, else a camera placeholder.
  Widget _coverThumb() {
    final saved = LiveEngineSession.instance.roomOrNull?.cover ?? '';
    Widget child;
    if (_pickedCover != null) {
      child = Image.file(_pickedCover!,
          width: 52.r, height: 52.r, fit: BoxFit.cover);
    } else if (saved.isNotEmpty) {
      child = ImageViewWidget(
        url: saved,
        width: 52.r,
        height: 52.r,
        boxFit: BoxFit.cover,
        displayName: _title.text,
      );
    } else {
      child = Container(
        width: 52.r,
        height: 52.r,
        color: AppRole.onDark.withValues(alpha: 0.12),
        child:
            Icon(Icons.camera_alt, color: AppRole.onDark.withValues(alpha: 0.7), size: 22.sp),
      );
    }
    return GestureDetector(
      onTap: _pickCover,
      child: Stack(
        clipBehavior: Clip.none,
        children: [
          ClipRRect(borderRadius: BorderRadius.circular(AppRadius.sm.r), child: child),
          PositionedDirectional(
            bottom: -4,
            end: -4,
            child: Container(
              padding: EdgeInsets.all(AppSpace.xs.r),
              decoration: BoxDecoration(
                color: AppRole.accent,
                shape: BoxShape.circle,
                border: Border.all(color: AppRole.onDark, width: 1),
              ),
              child: Icon(Icons.edit, color: AppRole.onAccent, size: 10.sp),
            ),
          ),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final controller = live.UTDRoomScope.maybeOf(context)?.controller ??
        LiveRoomData.instance.liveController;
    return Positioned(
      left: 16.w,
      right: 16.w,
      bottom: 28.h,
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          // Tools row — TikTok style: bare white icons + labels above the card.
          Row(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              _PreLiveTool(
                icon: Icons.cameraswitch_outlined,
                label: LiveStrings.flipCameraLabel.tr(),
                onTap: () => controller?.mediaController.switchCamera(),
              ),
              // The tools addons offer for the camera (beauty & filters).
              for (final tool in liveToolSlot.visible()) ...[
                AppSpace.section.wBox,
                _PreLiveTool(
                  icon: tool.builder.icon,
                  label: tool.builder.label(),
                  onTap: () => tool.builder.onTap(context),
                ),
              ],
              AppSpace.section.wBox,
              _PreLiveTool(
                icon: Icons.edit_outlined,
                label: LiveStrings.introLabel.tr(),
                onTap: _editIntro,
              ),
            ],
          ),
          AppSpace.lg.hBox,
          // Title card: broadcast cover thumb + title input (TikTok's layout).
          Container(
            padding: EdgeInsets.all(AppSpace.md.r),
            decoration: BoxDecoration(
              color: AppRole.shadow(0.55),
              borderRadius: BorderRadius.circular(AppRadius.lg.r),
            ),
            child: Row(
              children: [
                _coverThumb(),
                AppSpace.md.wBox,
                Expanded(
                  child: AppTextField.styled(
                    LiveStrings.liveStreamNameHint.tr(),
                    controller: _title,
                    cursorColor: AppRole.accent,
                    maxLength: 60,
                    textColor: AppRole.onDark,
                    hintStyle: context.bodyMedium.colorExt(AppRole.onDark.withValues(alpha: 0.54)),
                    border: InputBorder.none,
                    isTappedOutside: false,
                    contentPadding: EdgeInsets.zero,
                  ),
                ),
              ],
            ),
          ),
          AppSpace.lg.hBox,
          // Wide start pill — the app's own (kit button hidden via config).
          AppButton(
            label: LiveStrings.startGoLiveButton.tr(),
            size: AppButtonSize.lg,
            leading: Icon(Icons.podcasts, color: AppRole.onAccent, size: AppSize.icon.sp),
            onPressed: () {
              if (!WordFilter.allows(_title.text.trim()) ||
                  !WordFilter.allows(_intro.trim())) {
                return;
              }
              controller?.mediaController.goLive();
            },
          ),
        ],
      ),
    );
  }
}

/// The camera processor factory of the addon that offers one (the kit asks for a fresh processor per capture), or null.
LiveVideoProcessorFactory? _videoProcessorFactory() {
  final entries = liveVideoProcessorSlot.visible();
  return entries.isEmpty ? null : entries.first.builder;
}

/// The kit's PK configuration of the addon that offers one, or null (no PK).
live.UTDPkConfig? _pkConfig() {
  final entries = livePkConfigSlot.visible();
  return entries.isEmpty ? null : entries.first.builder();
}
