import 'dart:async';

import 'package:flutter/foundation.dart' show kDebugMode;
import 'package:flutter/material.dart';
import 'package:utd_media_client/utd_media_client.dart' show CameraPosition;

import '../api/token_api.dart' show UTDTokenDeniedException, UTDTokenProvider;
import '../controller/utd_room_controller.dart';
import '../minimizing/mini_overlay_machine.dart';
import '../models/ban_model.dart';
import '../models/role_model.dart';
import '../models/room_config.dart';
import '../models/token_response_model.dart';
import '../theme/utd_room_scope.dart';
import '../theme/utd_room_strings.dart';
import '../theme/utd_room_theme.dart';
import 'banned_dialog.dart';
import 'live_ended_dialog.dart';
import 'default_connect_error.dart';
import 'default_controls_bar.dart';
import 'default_message_list.dart';
import 'default_room_header.dart';
import 'live_stage.dart';
import 'pip_view.dart';
import 'pk_battle_overlay.dart';
import 'pk_invite_listener.dart';
import 'sheets/live_tile_action_sheet.dart';
import 'sheets/utd_sheet.dart';
import '../core/connection_prewarm.dart';
import '../core/error_catalog.dart';
import '../core/join_timeline.dart';
import '../core/log.dart';

/// A UTD-media-based video live room.
///
/// The host's camera fills the screen; up to [UTDLiveRoomConfig.maxGuestTiles]
/// invited guests appear as floating video tiles. There is no seat grid and no
/// separate background layer — the host video IS the background. The host enters
/// a self-preview and taps "Go Live" to publish (unless
/// [UTDLiveRoomConfig.autoHostCamera] is set). Audience can watch + chat and may
/// request to go live.
class UTDLiveRoom extends StatefulWidget {
  final String appId;

  final String userId;
  final String userName;
  final String roomId;
  final String roomOwnerId;

  /// Identities the app considers admins (owner -> host, these -> admin, rest ->
  /// audience). No engine round-trip; the engine only force-upgrades the owner.
  final Set<String> adminIds;

  /// Async source for [adminIds] when they are not known yet at build time
  /// (e.g. the app backend's enter-room response is still in flight). The
  /// token step never waits for it: everyone joins immediately with the
  /// best-known role, and when this future resolves the identities it lists
  /// join the HOST client's promotion targets — the owner promotes them to
  /// `admin` via the owner-only role endpoint as they appear in the room
  /// (see the owner-driven admin promotion in the room state). Clients never
  /// self-assert admin; only the resolved list on the owner's device matters.
  final Future<Set<String>> Function()? adminIdsResolver;

  /// Optional SYNC probe for the admin list at token time (no waiting): the
  /// enter-room response may have landed during the route transition, in
  /// which case the join can use an `admin` token directly.
  final Set<String> Function()? adminIdsNow;

  final UTDLiveRoomConfig config;
  final void Function(UTDRoomController controller)? onControllerReady;
  final void Function(bool isConnected)? onConnectionChanged;
  final void Function(Object error, StackTrace stackTrace)? onConnectError;
  /// Called, IN ADDITION to [onConnectError] (never instead of it), when the room fails to
  /// connect. `code` is the engine's stable error code (see [UTDErrorCode]; `unknown` when the
  /// error carries none) and `message` is the catalog's end-user text in the app's language
  /// (`en`, `ar`, `hi`; anything else gives English). Look the code up with [utdErrorInfo] for
  /// the developer hint and the recommended action.
  final void Function(String code, String message)? onError;


  /// Reuse an existing (already-connected) controller — e.g. restoring from a
  /// minimized overlay.
  final UTDRoomController? controller;

  /// Where the room's tokens come from: YOUR server. Required, the only way the kit gets a token (the kit holds no key that could mint
  /// one). Given a [UTDTokenRequest] (what the kit needs: the room, the user, the role it asks for, and `request.rejoin` on a redial) it
  /// returns the engine's answer as a [UTDTokenResponse]; your server forwards `request.toJson()['body']` to `POST /api/v1/token` with
  /// `X-App-Secret` and decides the identity and role itself. It is asked for the first token, for every redial after a drop and for every
  /// renewal. See `doc/upgrade-4.0-token-provider.md`.
  ///
  /// Prefetch: start your own request at tap time and answer the first call of the provider with that future; answer later calls
  /// (`request.rejoin`, renewals) with a new request. [utdTokenErrorFromResponse] turns the engine's answer into the kit's own exceptions;
  /// throw [UTDTokenDeniedException] to refuse without any screen. It also sets [UTDRoomController.tokenProvider] on the controller the
  /// widget uses.
  final UTDTokenProvider tokenProvider;

  const UTDLiveRoom({
    super.key,
    required this.appId,
    required this.tokenProvider,
    required this.userId,
    required this.userName,
    required this.roomId,
    required this.roomOwnerId,
    this.adminIds = const {},
    this.adminIdsResolver,
    this.adminIdsNow,
    this.config = const UTDLiveRoomConfig(),
    this.onControllerReady,
    this.onConnectionChanged,
    this.onConnectError,
    this.onError,
    this.controller,
  });

  @override
  State<UTDLiveRoom> createState() => _UTDLiveRoomState();
}

class _UTDLiveRoomState extends State<UTDLiveRoom> {
  late final UTDRoomController _controller;
  bool _connected = false;

  /// True while the host is in self-preview and has not yet tapped "Go Live".
  bool _showGoLive = false;

  /// True from the start for a host who will go through the preview (not [UTDLiveRoomConfig.autoHostCamera], and the kit's own Go Live
  /// button), until the live starts: the screen before Go Live shows the preview and its preparation buttons, not the chat. A custom
  /// header, chat or controls bar of the app is never hidden by this (the app owns its own screen).
  bool _preLive = false;

  /// Set when connect() fails and the consumer did not supply [onConnectError].
  Object? _connectError;
  StreamSubscription<UTDRoleChangeEvent>? _roleSnackSub;

  /// Two-page chrome carousel: page 0 = clear screen (video only), page 1 =
  /// full overlay UI. Starts on the overlay page; in the app's RTL layout
  /// going 1→0 (hide) is a leftward swipe and 0→1 (restore) a rightward one,
  /// matching the requested gesture.
  final PageController _overlayPageController = PageController(initialPage: 1);

  bool get _isHost => widget.userId == widget.roomOwnerId;

  bool get _hostWillPreview => _isHost && !widget.config.autoHostCamera && widget.config.showGoLiveButton;

  void _onPreLiveChanged() {
    if (!_controller.mediaController.isPreLive.value && _preLive && mounted) {
      setState(() => _preLive = false);
    }
  }

  @override
  void initState() {
    super.initState();

    if (UTDMiniOverlayMachine.instance.isMinimizing) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (mounted) {
          UTDMiniOverlayMachine.instance
              .changeState(UTDMiniOverlayState.inAudioRoom);
        }
      });
    }

    if (widget.controller != null && widget.controller!.isConnected) {
      _controller = widget.controller!;
      _controller.pauseVideoInBackground = widget.config.pauseVideoInBackground;
      _controller.leaveSeatOnAppKill = widget.config.leaveSeatOnAppKill;
      _controller.foregroundWhilePublishing = widget.config.foregroundWhilePublishing;
      _controller.foregroundTitle = widget.config.foregroundTitle;
      _controller.foregroundText = widget.config.foregroundText;
      _controller.mediaController.keepCameraOpenOnMute = widget.config.keepCameraOpenOnMute;
      _controller.initApi(appId: widget.appId);
      _controller.tokenProvider = widget.tokenProvider;
      // Wire the video-effects (beauty/filter) factory BEFORE connect so the
      // first camera capture carries the processor. Harmless on the reuse branch
      // (already-connected) — it applies to any subsequent re-capture.
      _controller.setVideoProcessorFactory(widget.config.buildVideoProcessor);
      _connected = true;
      // A host restored from the minimized overlay while still on the preview is still on the preview, Go Live button included.
      _preLive = _hostWillPreview && _controller.mediaController.isPreLive.value;
      _showGoLive = _preLive;
      widget.onControllerReady?.call(_controller);
      // Re-entering an already-connected room (restored from minimize): re-arm
      // OS PiP for this freshly-mounted screen.
      _controller.pip.armIfEnabled();
      // Re-arm owner-driven admin promotion on this fresh State (the prior State's
      // participantsStream listener was cancelled on its dispose). Idempotent: already-admin
      // identities are skipped, so it only catches admins who join during the restored session.
      if (_isHost) _armOwnerAdminPromotion();
    } else {
      _controller = widget.controller ?? UTDRoomController(tokenProvider: widget.tokenProvider);
      _controller.pauseVideoInBackground = widget.config.pauseVideoInBackground;
      _controller.leaveSeatOnAppKill = widget.config.leaveSeatOnAppKill;
      _controller.foregroundWhilePublishing = widget.config.foregroundWhilePublishing;
      _controller.foregroundTitle = widget.config.foregroundTitle;
      _controller.foregroundText = widget.config.foregroundText;
      _controller.mediaController.keepCameraOpenOnMute = widget.config.keepCameraOpenOnMute;
      _controller.initApi(appId: widget.appId);
      _controller.tokenProvider = widget.tokenProvider;
      // Wire the video-effects (beauty/filter) factory BEFORE connect so the
      // first camera capture carries the processor. Harmless on the reuse branch
      // (already-connected) — it applies to any subsequent re-capture.
      _controller.setVideoProcessorFactory(widget.config.buildVideoProcessor);
      // Publish quality must also land BEFORE connect — it is baked into the
      // the media engine RoomOptions at Room construction (default: HD 720p).
      _controller.setVideoQuality(widget.config.videoQuality);
      widget.onControllerReady?.call(_controller);
      _preLive = _hostWillPreview;
      _connect();
    }
    _controller.mediaController.isPreLive.addListener(_onPreLiveChanged);

    // Bans handled entirely inside the package (dialog → leave → onClose hook).
    _controller.onBanned = _handleBanned;

    // The app's chosen invitation window, applied to every "go live" invite
    // this room sends (the engine enforces it and tells both sides when it
    // closes).
    _controller.invitationTimeout = widget.config.invitationTimeout;

    // The app's permission requester, when it gave one (a requester set on the controller itself is left alone).
    final requestPermission = widget.config.requestPermission;
    if (requestPermission != null) {
      _controller.seatController.requestPermission = requestPermission;
      _controller.mediaController.requestPermission = requestPermission;
    }

    // An accepted invitation that could not put the user on stage must not fail
    // into silence — the reported shape of every invitation bug so far.
    _controller.onInvitationFailed = (reason) {
      if (!mounted) return;
      ScaffoldMessenger.maybeOf(context)?.showSnackBar(
        SnackBar(content: Text(widget.config.resolveStrings().actionFailed)),
      );
    };
    // Host leaving ends the live for every other client (same dialog→leave→
    // onClose funnel as bans). ??= so a host app can override it.
    _controller.onLiveEnded ??= _handleLiveEnded;
    // Default force-exit only if the host did not wire its own (??= so host wins).
    _controller.onForceExit ??= _handleForceExit;

    if (widget.config.headerWidget == null &&
        widget.config.foregroundWidget == null) {
      _roleSnackSub = _controller.roleChangeStream.listen((e) {
        if (!mounted) return;
        if (e.identity != _controller.localIdentity) return;
        utdShowSnack(
            context, widget.config.resolveStrings().roleChangedTo(e.role));
      });
    }
  }

  Future<void> _connect() async {
    // Tile-layout capacity: host slot + guest tiles (the engine stage is
    // uncapped; this only sizes the UI strip).
    final seatCount = widget.config.maxGuestTiles + 1;
    final joinWatch = Stopwatch()..start();
    UTDJoinTimeline.begin(widget.roomId);
    // Warm the RTC edge remembered from the last join while the token request
    // is in flight (no-op on a first launch; HEAD only, never throws).
    unawaited(UTDConnectionPrewarm.prewarmRtc());
    try {
      // Server-authoritative roles: only the verified owner is host; everyone
      // else joins as audience. The OWNER promotes admins/co-publishers after
      // join (see _armOwnerAdminPromotion + the stage), so the client never
      // self-asserts admin (the engine would clamp it anyway).
      final role = _isHost ? 'host' : 'audience';
      UTDJoinTimeline.mark('tokenReq');
      if (kDebugMode) {
        utdLog(() => 
            '[JOIN_TT] live tokenReq role=$role +${joinWatch.elapsedMilliseconds}ms');
      }
      // The per-user bearer reaches the in-room API clients through the controller (it applies the answer).
      final tokenResponse = await _controller.requestToken(
        identity: widget.userId,
        roomName: widget.roomId,
        roomOwnerId: widget.roomOwnerId,
        role: role,
        name: widget.userName,
        // type defaults to 'live_stream' — always the unbounded seatless stage.
        // No seat_count/seat_mode/host_seat is sent.
      );

      UTDJoinTimeline.mark('tokenResp');
      await _controller.connect(
        url: tokenResponse.url,
        token: tokenResponse.token,
        seatCount: seatCount,
        // The host enables the mic at "Go Live" (or autoHostCamera); audience
        // never publishes on join. So never enable the mic at connect.
        enableMicOnJoin: false,
        useSpeaker: widget.config.useSpeakerWhenJoining,
        userAttributes: widget.config.userInRoomAttributes,
        roomName: widget.roomId,
        // Lets the controller detect the host leaving and end the live for
        // every other client.
        hostIdentity: widget.roomOwnerId,
      );

      if (kDebugMode) {
        utdLog(() => 
            '[JOIN_TT] live connected +${joinWatch.elapsedMilliseconds}ms');
      }
      UTDJoinTimeline.mark('connected');
      UTDJoinTimeline.flush();
      if (!mounted) return;
      setState(() => _connected = true);
      widget.onConnectionChanged?.call(true);
      _controller.pip.armIfEnabled();
      if (_isHost) {
        _armOwnerAdminPromotion();
      }
      await _startHostFlow();
    } on UTDTokenDeniedException catch (e, st) {
      // The app's server said "no, do not ask again": no ban dialog, no error screen, no retry.
      utdLog(() => '[UTDLiveRoom] token denied: ${e.message}');
      if (mounted) {
        widget.onConnectionChanged?.call(false);
        if (e.code != null) {
          _reportCode(e.code!);
        } else {
          _reportError(e);
        }
        final handler = widget.onConnectError;
        if (handler != null) {
          handler(e, st);
        } else {
          unawaited(_exitOnError());
        }
      }
    } on UTDBannedException catch (_) {
      if (mounted) {
        widget.onConnectionChanged?.call(false);
        _controller.notifyBannedFromToken();
        _reportCode(UTDErrorCode.userBanned);
      }
    } catch (e, st) {
      utdLog(() => '[UTDLiveRoom] connect failed: $e\n$st');
      if (mounted) {
        widget.onConnectionChanged?.call(false);
        _reportError(e);
        if (widget.onConnectError != null) {
          widget.onConnectError!(e, st);
        } else {
          setState(() => _connectError = e);
        }
      }
    }
  }

  /// Identities the OWNER will promote to `admin` (moderators). Seeded from
  /// [UTDLiveRoom.adminIds] + the sync [UTDLiveRoom.adminIdsNow] probe + the
  /// async [UTDLiveRoom.adminIdsResolver]. Only meaningful on the host client.
  final Set<String> _adminTargets = {};

  /// Identities already promoted (or in flight) — guards against re-promoting on
  /// every participant event. Dropped on failure so a later event retries.
  final Set<String> _promoting = {};
  StreamSubscription<void>? _adminPromoteSub;

  /// Owner-driven, server-authoritative admin promotion. A client can't be
  /// trusted to declare itself admin (the engine clamps non-owners to audience),
  /// so the OWNER promotes the configured admin identities via the role endpoint
  /// once they are present in the room. Admins moderate but do NOT publish —
  /// publishing is the separate stage flow.
  void _armOwnerAdminPromotion() {
    if (!_isHost) return;
    _adminTargets.addAll(widget.adminIds);
    if (widget.adminIdsNow != null) {
      try {
        _adminTargets.addAll(widget.adminIdsNow!());
      } catch (_) {}
    }
    widget.adminIdsResolver?.call().then((ids) {
      if (!mounted) return;
      _adminTargets.addAll(ids);
      _promotePresentAdmins();
    }).catchError((Object e) {
      utdLog(() => '[UTDLiveRoom] adminIdsResolver failed (non-fatal): $e');
    });
    // Promote as admins join (and on the initial seed).
    _adminPromoteSub =
        _controller.participantsStream.listen((_) => _promotePresentAdmins());
    _promotePresentAdmins();
  }

  void _promotePresentAdmins() {
    if (!_isHost || !mounted || !_controller.isConnected) return;
    for (final id in _adminTargets) {
      if (id == widget.roomOwnerId || _promoting.contains(id)) continue;
      if (!_controller.participants.any((p) => p.id == id)) continue;
      final role = _controller.getParticipantRole(id);
      if (role == 'admin' || role == 'host') {
        _promoting.add(id);
        continue;
      }
      _promoting.add(id);
      _promoteOne(id);
    }
  }

  Future<void> _promoteOne(String id) async {
    try {
      await _controller.changeRole(targetIdentity: id, role: 'admin');
    } catch (e) {
      // Allow a later participant event to retry (e.g. the engine participants
      // row lagged the join).
      _promoting.remove(id);
      utdLog(() => '[UTDLiveRoom] promote admin failed (non-fatal): $e');
    }
  }

  /// Host go-live experience: self-preview → "Go Live" (default), or publish
  /// immediately when [UTDLiveRoomConfig.autoHostCamera] is set. Audience: no-op.
  Future<void> _startHostFlow() async {
    if (!_isHost) return;
    final position = widget.config.frontCameraOnJoin
        ? CameraPosition.front
        : CameraPosition.back;
    if (widget.config.autoHostCamera) {
      await _controller.mediaController.goLive();
      return;
    }
    await _controller.mediaController.startPreview(position: position);
    if (mounted) setState(() => _showGoLive = true);
  }

  Future<void> _goLive() async {
    await _controller.mediaController.goLive();
    // A Go Live that did not start the live (the connection was down, the publish failed) leaves the host on the preview, button included.
    if (mounted && _controller.mediaController.liveStartedAt.value != null) setState(() => _showGoLive = false);
  }

  void _handleForceExit() => unawaited(_forceExit());

  Future<void> _forceExit() async {
    final strings = widget.config.resolveStrings();
    if (mounted) utdShowSnack(context, strings.connectionLost);
    final onClose = _controller.minimize.config?.onClose;
    await _controller.leave();
    if (mounted) Navigator.of(context).popUntil((route) => route.isFirst);
    onClose?.call();
  }

  Future<void> _handleBanned(UTDBanNotice notice) =>
      _exitRoomThenNotify((ctx) => showUTDBannedDialog(ctx, notice));

  /// The host left → end the live for this (non-host) client. Same funnel as a
  /// ban, and the same bug: the viewer sat in an ended live until they tapped.
  Future<void> _handleLiveEnded() =>
      _exitRoomThenNotify((ctx) => showUTDLiveEndedDialog(ctx));

  /// Take the user OUT first; tell them after.
  ///
  /// This used to await the dialog and leave once it was dismissed, so a banned
  /// user stayed connected — hearing the room, and on a seat still able to
  /// speak — for as long as the dialog sat there. Tapping nothing meant leaving
  /// never happened at all: a ban the moderator had already applied, that the
  /// person could simply decline.
  ///
  /// The notice is not a confirmation. The room is left, the route is popped and
  /// the host's teardown runs first; the dialog then reports what happened, over
  /// whatever screen the user landed on.
  ///
  /// [show] is given a context that OUTLIVES the pop — the app's navigator key
  /// when the host wired one, otherwise the room navigator itself, captured
  /// before anything is torn down. `context` is dead by then.
  Future<void> _exitRoomThenNotify(
    Future<void> Function(BuildContext ctx) show,
  ) async {
    final navigator = mounted ? Navigator.maybeOf(context) : null;
    final onClose = _controller.minimize.config?.onClose;
    final minimized = _controller.minimize.isMinimizing;

    // 1. Out of the media session. Nothing below is allowed to delay this.
    if (minimized) {
      // close(): leave, dismiss the floating overlay, fire the host onClose.
      await _controller.minimize.close();
    } else {
      await _controller.leave();
    }

    // 2. Out of the room UI. popUntil (not maybePop) so a host
    //    PopScope(canPop:false) on the room screen cannot intercept it, and so
    //    any sheets or dialogs stacked over the room go with it.
    navigator?.popUntil((route) => route.isFirst);

    // 3. App-level teardown (RTM, app events, RoomStateManager…). minimize.close()
    //    already fired it.
    if (!minimized) onClose?.call();

    // 4. Now say why.
    final ctx = _controller.navigatorKey?.currentContext ?? navigator?.context;
    if (ctx != null && ctx.mounted) await show(ctx);
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _controller.minimize.captureNavigation(context);
  }

  void _reportError(Object error) => _reportCode(utdErrorCodeOf(error));

  void _reportCode(String code) {
    if (widget.onError == null) return;
    final lang = Localizations.maybeLocaleOf(context)?.languageCode ?? 'en';
    utdDeliverError(widget.onError, code, lang);
  }

  void _retry() {
    setState(() => _connectError = null);
    _connect();
  }

  Future<void> _exitOnError() async {
    final onClose = _controller.minimize.config?.onClose;
    await _controller.leave();
    if (!mounted) return;
    Navigator.of(context).popUntil((route) => route.isFirst);
    onClose?.call();
  }

  @override
  void dispose() {
    _roleSnackSub?.cancel();
    _adminPromoteSub?.cancel();
    _controller.mediaController.isPreLive.removeListener(_onPreLiveChanged);
    _overlayPageController.dispose();
    _controller.pip.disarm();
    if (!_controller.minimize.isMinimizing) {
      _controller.dispose();
    }
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final theme = widget.config.theme;
    final strings = widget.config.resolveStrings();

    return ValueListenableBuilder<bool>(
      valueListenable: _controller.pip.isInPip,
      builder: (context, inPip, child) =>
          inPip ? UTDPipView(controller: _controller) : child!,
      child: UTDRoomScope(
        theme: theme,
        strings: strings,
        controller: _controller,
        hostSeatIndex: widget.config.hostSeatIndex,
        roomOwnerId: widget.roomOwnerId,
        child: Scaffold(
          backgroundColor: theme.background,
          body: Stack(
            children: [
              // Base layer: the full-bleed video stage (host fills the screen).
              // Guest tiles are rendered SEPARATELY above the chrome PageView —
              // the scrollable is hit-test opaque and would swallow tile taps.
              if (_connected)
                Positioned.fill(
                  child: UTDLiveStage(
                    controller: _controller,
                    config: widget.config,
                    roomOwnerId: widget.roomOwnerId,
                    showGuestTiles: false,
                  ),
                )
              else if (_connectError != null)
                Positioned.fill(
                  child: UTDConnectErrorView(
                    theme: theme,
                    strings: strings,
                    onRetry: _retry,
                    onExit: _exitOnError,
                    error: _connectError,
                  ),
                )
              else
                // Connecting skeleton: a stage-shaped dark gradient (the host
                // video IS the background) with a subtle indicator — instant
                // visual structure instead of a bare spinner on black.
                Positioned.fill(
                  child: DecoratedBox(
                    decoration: const BoxDecoration(
                      gradient: LinearGradient(
                        begin: Alignment.topCenter,
                        end: Alignment.bottomCenter,
                        colors: [
                          Color(0xFF2A2A33),
                          Color(0xFF17171D),
                          Color(0xFF0E0E12),
                        ],
                      ),
                    ),
                    child: Center(
                      child: SizedBox(
                        width: 28,
                        height: 28,
                        child: CircularProgressIndicator(
                          strokeWidth: 2.5,
                          color: Colors.white.withValues(alpha: 0.6),
                        ),
                      ),
                    ),
                  ),
                ),

              // PK backdrop — ABOVE the video stage, BELOW everything else.
              //
              // During a battle the lower part of the screen is painted black
              // so the host's full-screen camera does not show through under
              // the two panes. It has to be HERE, under the chrome: painted
              // with the overlay (above the chrome) it covered the chat, the
              // contribution rail and the controls bar for the whole battle — the
              // widgets were still there and still took taps, behind an opaque
              // rectangle. Reported by an integrator on 2026-09-20, with the
              // consequence spelled out: no visible contribution button means no
              // contributions, and contributions are the revenue of the battle.
              if (_connected && widget.config.pkConfig != null)
                Positioned.fill(
                  child: UTDPkBackdrop(
                    controller: _controller,
                    config: widget.config.pkConfig!,
                  ),
                ),

              // Overlays (header top, chat bottom-start, controls bottom).
              // bottomStart (not bottomLeft): the chat column must hug the
              // reading edge — right in RTL locales, left in LTR.
              //
              // The whole chrome lives in a two-page horizontal PageView —
              // "a screen over the screen": swiping toward the reading
              // direction slides every overlay away for an unobstructed view
              // of the video, swiping back restores it (owner request
              // 2026-06-11). Inner horizontal scrollables (visitor strip)
              // win over the PageView inside their own bounds, as usual.
              if (_connected)
                Positioned.fill(
                  child: PageView(
                    controller: _overlayPageController,
                    physics: const ClampingScrollPhysics(),
                    children: [
                      // Page 0 — the "clear screen": nothing but the video.
                      // The scrollable is hit-test-opaque, so stage taps must
                      // be re-emitted from INSIDE the page (tap-hearts).
                      GestureDetector(
                        behavior: HitTestBehavior.opaque,
                        onTap: widget.config.onStageTap,
                        child: const SizedBox.expand(),
                      ),
                      // Page 1 — chrome. A bottom-layer detector catches taps
                      // that fall through the chrome's transparent gaps (the
                      // chrome widgets keep winning their own taps), since the
                      // PageView blocks them from reaching the stage below.
                      Stack(
                        children: [
                          if (widget.config.onStageTap != null)
                            Positioned.fill(
                              child: GestureDetector(
                                behavior: HitTestBehavior.opaque,
                                onTap: widget.config.onStageTap,
                                child: const SizedBox.expand(),
                              ),
                            ),
                          SafeArea(
                        child: Column(
                          children: [
                            widget.config.headerWidget ??
                                UTDDefaultRoomHeader(
                                  controller: _controller,
                                  enableMinimize: widget.config.enableMinimize,
                                ),
                            Expanded(
                              // A custom messagesWidget gets the WHOLE area
                              // between the header and the controls bar and
                              // manages its own size/alignment (the app's
                              // tabbed chat anchors itself bottom-start and
                              // can expand up to just below the header). Only
                              // the built-in default keeps the legacy 0.72×0.6
                              // bottom-start framing.
                              child: widget.config.messagesWidget ??
                                  (_preLive
                                      ? const SizedBox.shrink()
                                      : Align(
                                    alignment: AlignmentDirectional.bottomStart,
                                    child: FractionallySizedBox(
                                      widthFactor: 0.72,
                                      heightFactor: 0.6,
                                      child: UTDDefaultMessageList(
                                        chatController:
                                            _controller.chatController,
                                      ),
                                    ),
                                  )),
                            ),
                            widget.config.controlsBarWidget ??
                                (widget.config.showControlsBar
                                    ? UTDDefaultControlsBar(
                                        controller: _controller,
                                        onEffectsTap:
                                            widget.config.onEffectsTap)
                                    : const SizedBox()),
                          ],
                        ),
                      ),
                        ],
                      ),
                    ],
                  ),
                ),

              // Guest tiles layer — ABOVE the chrome PageView so tile taps
              // (action sheet) keep working; visible in clear-screen mode too.
              if (_connected)
                Positioned.fill(
                  child: UTDLiveStage(
                    controller: _controller,
                    config: widget.config,
                    roomOwnerId: widget.roomOwnerId,
                    showHost: false,
                    onGuestTileTap: (ctx, seat) => UTDLiveTileActionSheet.show(
                      ctx,
                      controller: _controller,
                      seat: seat,
                    ),
                  ),
                ),

              // PK battle: the two host panes, the score bar, the countdown
              // and the result flash. Above the chrome so the panes are not
              // hidden by it; its lower band paints NOTHING and takes no
              // touch, so the chat, the contribution rail and the controls bar below
              // stay visible and tappable — the black behind them is the
              // separate backdrop layer mounted further down this Stack.
              // Paints nothing at all until a battle is active.
              if (_connected && widget.config.pkConfig != null)
                Positioned.fill(
                  child: UTDPkBattleOverlay(
                    controller: _controller,
                    config: widget.config.pkConfig!,
                    theme: theme,
                    strings: strings,
                  ),
                ),

              // PK incoming-invite dialog driver (renders nothing itself).
              // MUST be Positioned: a Stack sizes itself to its largest
              // NON-positioned child, so an unpositioned 0x0 listener here
              // collapses the whole room Stack to 0x0 (black screen) — every
              // other child is Positioned. Regression: stack_collapse test.
              if (_connected && widget.config.pkConfig != null)
                Positioned(
                  left: 0,
                  top: 0,
                  child: UTDPkInviteListener(
                    controller: _controller,
                    config: widget.config.pkConfig!,
                    theme: theme,
                    strings: strings,
                  ),
                ),

              // Host "Go Live" button (only while in self-preview, and only
              // when the app did not take over the composer UI).
              if (_connected && _showGoLive && widget.config.showGoLiveButton)
                Positioned(
                  left: 0,
                  right: 0,
                  bottom: 96,
                  child: Center(child: _goLiveButton(theme, strings)),
                ),

              // Beauty/filters during self-preview — hosts pick their look
              // BEFORE going live (the controls bar carries the button after).
              if (_connected &&
                  _showGoLive &&
                  widget.config.onEffectsTap != null &&
                  (widget.config.controlsBarWidget != null || !widget.config.showControlsBar))
                PositionedDirectional(
                  end: 16,
                  bottom: 104,
                  child: _previewEffectsButton(theme),
                ),

              if (widget.config.foregroundWidget != null)
                Positioned.fill(child: widget.config.foregroundWidget!),
            ],
          ),
        ),
      ),
    );
  }

  Widget _previewEffectsButton(UTDRoomTheme theme) {
    return GestureDetector(
      onTap: () => widget.config.onEffectsTap!(context),
      child: Container(
        width: 44,
        height: 44,
        decoration: BoxDecoration(
          shape: BoxShape.circle,
          color: theme.iconButtonBackground,
        ),
        child: Icon(Icons.auto_awesome, color: theme.onSurface, size: 22),
      ),
    );
  }

  Widget _goLiveButton(UTDRoomTheme theme, UTDRoomStrings strings) {
    return ElevatedButton.icon(
      onPressed: _goLive,
      icon: const Icon(Icons.podcasts),
      label: Text(strings.goLive),
      style: ElevatedButton.styleFrom(
        backgroundColor: theme.primary,
        foregroundColor: Colors.white,
        padding: const EdgeInsets.symmetric(horizontal: 28, vertical: 14),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(28)),
        textStyle: const TextStyle(fontSize: 16, fontWeight: FontWeight.bold),
      ),
    );
  }
}
