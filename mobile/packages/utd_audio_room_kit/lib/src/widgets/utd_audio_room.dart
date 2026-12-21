import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart' show SystemUiOverlayStyle;

import '../api/token_api.dart' show UTDTokenDeniedException;
import '../core/token_source.dart' show UTDTokenProvider;
import '../controller/utd_room_controller.dart';
import '../core/connection_prewarm.dart';
import '../core/join_timeline.dart';
import '../minimizing/mini_overlay_machine.dart';
import '../models/ban_model.dart';
import '../models/room_config.dart';
import '../models/participant_model.dart';
import '../models/room_mode.dart';
import '../theme/utd_room_scope.dart';
import '../models/slots.dart';
import '../models/seat_layout.dart';
import '../models/seat_model.dart';
import '../models/token_response_model.dart';
import 'banned_dialog.dart';
import 'default_connect_error.dart';
import 'default_message_list.dart';
import 'pip_view.dart';
import '../theme/utd_room_theme.dart';
import 'default_controls_bar.dart';
import 'default_room_header.dart';
import 'seat_grid.dart';
import 'seat_widget.dart';
import '../core/error_catalog.dart';
import '../core/engine_refusal.dart' show utdIsTerminalRefusal;
import '../core/log.dart';
import 'sheets/seat_action_sheet.dart';

class UTDAudioRoom extends StatefulWidget {
  final String appId;

  final String userId;
  final String userName;
  final String roomId;
  final String roomOwnerId;

  /// The name of the room in the default header. Without it the header shows [roomId].
  final String? roomTitle;

  /// The picture of the room in the default header (without it: the first letter of the name).
  final String? roomAvatarUrl;

  /// Identities the app considers admins (from its own enter-room admin list).
  /// Used to request the `admin` role at join — owner is always `host`, anyone
  /// in this set is `admin`, everyone else is `audience`.
  final Set<String> adminIds;

  /// Optional async source for the admin list when [adminIds] is empty at
  /// build (the app usually learns the admins from its enter-room API AFTER
  /// this widget builds). When the kit mints its own token (no
  /// [tokenProvider]) and the best-known role would be `audience`, the join
  /// AWAITS this future (capped at 5s) and mints the token with the resolved
  /// role — an admin connects as `admin` from the first frame, with
  /// server-side RTC permissions granted at issuance. If the resolver is
  /// slower than the cap or throws, the join proceeds with the best-known
  /// role instead of blocking on a degraded backend. Not consulted when
  /// [tokenProvider] supplies the token — the app backend decides the role
  /// it mints there.
  ///
  /// (The former design joined immediately as `audience` and self-upgraded
  /// post-connect through the engine role endpoint. Under server-signed
  /// bearer auth the engine rightly ignores the client-asserted actor, so
  /// the upgrade always 403'd and the kit fell back to a full silent
  /// reconnect — an audible audio cut on every admin join.)
  final Future<Set<String>> Function()? adminIdsResolver;

  /// Optional SYNC probe for the admin list at token time (no waiting): the
  /// enter-room response may have landed during the route transition, in
  /// which case the join can use an `admin` token directly and no upgrade
  /// round-trip is needed.
  final Set<String> Function()? adminIdsNow;

  final String layoutMode;
  final UTDAudioRoomConfig config;
  /// Called once, after the first frame, with the room controller (wire `navigatorKey`, minimize and so on here). Before 4.1.0 it was called
  /// from `initState`, where a `setState` in it threw "setState() called during build"; it is safe now.
  final void Function(UTDRoomController controller)? onControllerReady;
  final void Function(bool isConnected)? onConnectionChanged;
  final void Function(int index, SeatState seat)? onSeatTap;
  final void Function(List<SeatState> seats)? onSeatChanged;

  /// Called ONCE when the user held a seat before a connection drop and, after the session came back and the room state was read again,
  /// the seat is not theirs any more (the engine released it while the connection was down, or someone else took it). [onError] gets the
  /// code `seat_lost` with the catalog message too. When the engine still shows the user on a seat nothing is called and the seat is shown
  /// again. The microphone is your call: a user without a seat cannot publish. See [UTDSeatLostReason].
  final void Function(UTDSeatLostReason reason, int seatIndex)? onSeatLost;
  final void Function(Object error, StackTrace stackTrace)? onConnectError;

  /// Called, IN ADDITION to [onConnectError] (never instead of it), when the room fails to
  /// connect. `code` is the engine's stable error code (see [UTDErrorCode]; `unknown` when the
  /// error carries none) and `message` is the catalog's end-user text in the app's language
  /// (`en`, `ar`, `hi`; anything else gives English). Look the code up with [utdErrorInfo] for
  /// the developer hint and the recommended action.
  final void Function(String code, String message)? onError;

  final UTDRoomController? controller;

  /// Where the room's tokens come from: YOUR server. Required, the only way the kit gets a token (the kit holds no key that could mint
  /// one). Given a [UTDTokenRequest] (what the kit needs: the room, the user, the role and seats it wants, and `request.rejoin` on a
  /// redial) it returns the engine's answer as a [UTDTokenResponse]; your server forwards `request.toJson()['body']` to
  /// `POST /api/v1/token` with `X-App-Secret` and decides the identity and role itself. It is asked for the first token, for every redial
  /// after a drop and for every renewal. See `doc/upgrade-4.0-token-provider.md`.
  ///
  /// Prefetch: start your own request at tap time (compute the seat parameters with [resolveTokenSeatParams] so it matches the widget's
  /// own) and answer the first call with that future; answer later calls (`request.rejoin`, renewals) with a new request.
  ///
  /// If the provider throws, the widget asks it again twice (after 0.4 s and 1.2 s) and, when it still fails, the join fails with the
  /// PROVIDER's own error (a final refusal is not asked again). [utdTokenErrorFromResponse] turns the engine's answer into the kit's
  /// own exceptions. It also sets [UTDRoomController.tokenProvider] on the controller the widget uses.
  final UTDTokenProvider tokenProvider;

  /// The waits before the provider is asked again after a failure (two retries). Test seam.
  @visibleForTesting
  static List<Duration> tokenRetryDelays = const [Duration(milliseconds: 400), Duration(milliseconds: 1200)];

  final List<UTDRoomMode> modes;

  @Deprecated('Use modes parameter instead')
  final Widget Function(
    List<SeatState> seats,
    Widget Function(int seatIndex) seatWidgetCreator,
  )?
  containerBuilder;

  const UTDAudioRoom({
    super.key,
    required this.appId,
    required this.tokenProvider,
    required this.userId,
    required this.userName,
    required this.roomId,
    required this.roomOwnerId,
    this.roomTitle,
    this.roomAvatarUrl,
    this.adminIds = const {},
    this.adminIdsResolver,
    this.adminIdsNow,
    this.layoutMode = '3',
    this.config = const UTDAudioRoomConfig(),
    this.onControllerReady,
    this.onConnectionChanged,
    this.onSeatTap,
    this.onSeatChanged,
    this.onSeatLost,
    this.onConnectError,
    this.onError,
    @Deprecated('Use modes parameter instead') this.containerBuilder,
    this.controller,
    this.modes = const [],
  });

  /// Resolves the seat-related token request parameters exactly as this
  /// widget does at connect time: the mode is looked up by [layoutMode] in
  /// [modes] (falling back to [UTDRoomMode.defaultMode]), and the seat fields
  /// are only sent for the host — the owner defines the room layout, everyone
  /// else inherits it. Use this when prefetching a token at tap time (see
  /// [tokenProvider]) so the prefetch carries parameters IDENTICAL to the
  /// widget's own request.
  static UTDTokenSeatParams resolveTokenSeatParams({
    required String layoutMode,
    required bool isHost,
    List<UTDRoomMode> modes = const [],
  }) {
    // Last match wins, mirroring UTDRoomController.registerModes (map put).
    var mode = UTDRoomMode.defaultMode;
    for (final m in modes) {
      if (m.id == layoutMode) mode = m;
    }
    return UTDTokenSeatParams(
      seatCount: isHost ? mode.seatCount : null,
      seatMode: isHost ? 'free' : null,
      hostSeat: isHost ? 0 : null,
      modeId: isHost ? layoutMode : null,
    );
  }

  @override
  State<UTDAudioRoom> createState() => _UTDAudioRoomState();
}

/// Seat-related token request parameters resolved from a layout mode —
/// see [UTDAudioRoom.resolveTokenSeatParams]. All fields are null for
/// non-host joins (the engine ignores seat parameters from non-owners).
class UTDTokenSeatParams {
  const UTDTokenSeatParams({
    this.seatCount,
    this.seatMode,
    this.hostSeat,
    this.modeId,
  });

  final int? seatCount;
  final String? seatMode;
  final int? hostSeat;
  final String? modeId;
}

class _UTDAudioRoomState extends State<UTDAudioRoom> {
  late final UTDRoomController _controller;
  bool _connected = false;

  // True once the token response landed. The token step is where a ban is
  // rejected (UTDBannedException), so past this point the user is allowed to
  // see room content — the real room body renders immediately, fed by the
  // REST seat snapshot racing the RTC dial, instead of holding the grey
  // skeleton for the whole WSS+ICE establishment.
  bool _tokenReady = false;

  // The connect failure, when the consumer supplied no onConnectError. Drives the
  // built-in error view (Retry/Exit, or a not-activated message for a forbidden 403)
  // instead of leaving the connecting skeleton up forever.
  Object? _connectError;
  VoidCallback? _seatChangedListener;

  /// The room body (seats/chat/controls) is shown from token receipt onward;
  /// live features light up when [_connected] flips.
  bool get _showRoomBody => _connected || _tokenReady;

  @override
  void initState() {
    super.initState();

    // Publish the dev-set seat layout BEFORE the first build, so every size
    // consumer (computeSeatSize call sites, the grid, the connecting skeleton,
    // and the app-side SeatMetrics) reads this room's values from the start.
    UTDSeatLayout.active = widget.config.seatLayout;

    if (UTDMiniOverlayMachine.instance.isMinimizing) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (mounted) {
          UTDMiniOverlayMachine.instance.changeState(
            UTDMiniOverlayState.inAudioRoom,
          );
        }
      });
    }

    if (widget.controller != null && widget.controller!.isConnected) {
      _controller = widget.controller!;
      _controller.initApi(appId: widget.appId);
      _controller.tokenProvider = widget.tokenProvider;
      _controller.registerModes(widget.modes);
      _connected = true;
      _notifyControllerReady();
      _listenSeatChanges();
      // Re-entering an already-connected room (restored from minimize): re-arm
      // OS PiP for this freshly-mounted screen. (Mirrors live kit initState.)
      _controller.pip.armIfEnabled();
    } else {
      _controller = widget.controller ?? UTDRoomController(tokenProvider: widget.tokenProvider);
      _controller.initApi(appId: widget.appId);
      _controller.tokenProvider = widget.tokenProvider;
      _controller.registerModes(widget.modes);
      _notifyControllerReady();
      _connect();
    }

    // Localized strings for controller-emitted room-chat lines (admin
    // promote/demote announcements). Covers both branches above.
    _controller.strings = widget.config.resolveStrings();

    // The background foreground service (notification text/icon, or off) is the app's choice per room.
    _controller.roomManager.session.foreground.config = widget.config.foregroundService;

    // The kit's own dialogs (speaker invitation, ban) are drawn with the room theme.
    _controller.dialogTheme = widget.config.theme;

    // The app's permission requester, when it gave one (a requester set on the controller itself is left alone).
    final requestPermission = widget.config.requestPermission;
    if (requestPermission != null) {
      _controller.seatController.requestPermission = requestPermission;
    }

    // Handle bans entirely inside the package: show the banned dialog, leave
    // the room, then trigger the host app's exit via the minimize onClose hook.
    _controller.onBanned = _handleBanned;

    // An accepted invitation that could not seat the user used to fail into
    // silence. Surface the reason; apps override via controller.onInvitationFailed.
    _controller.onInvitationFailed = _handleInvitationFailed;

    // The app's chosen invitation window, applied to every invite this room
    // sends (the engine enforces it and tells both sides when it closes).
    _controller.invitationTimeout = widget.config.invitationTimeout;
  }

  void _handleInvitationFailed(UTDInvitationFailure reason) {
    if (!mounted) return;
    final strings = widget.config.resolveStrings();
    final msg = switch (reason) {
      UTDInvitationFailure.expired => strings.invitationExpired,
      UTDInvitationFailure.seatUnavailable => strings.invitationSeatTaken,
      UTDInvitationFailure.unknown => strings.actionFailed,
    };
    ScaffoldMessenger.maybeOf(
      context,
    )?.showSnackBar(SnackBar(content: Text(msg)));
  }

  Future<void> _handleBanned(UTDBanNotice notice) =>
      _exitRoomThenNotify((ctx) => showUTDBannedDialog(ctx, notice, theme: widget.config.theme));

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
    navigator?.popUntil(widget.config.exitPopUntil ?? (route) => route.isFirst);

    // 3. App-level teardown (messaging, effects, RoomStateManager…). minimize.close()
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

  void _handleSeatLost(UTDSeatLostReason reason, int seatIndex) {
    if (!mounted) return;
    _reportCode(UTDErrorCode.seatLost);
    widget.onSeatLost?.call(reason, seatIndex);
  }

  void _listenSeatChanges() {
    _controller.seatController.onSeatLost = _handleSeatLost;
    _controller.seatController.onKitError = (code) {
      if (mounted) _reportCode(code);
    };
    if (widget.onSeatChanged != null) {
      _seatChangedListener = () {
        widget.onSeatChanged!(_controller.seatController.seats.value);
      };
      _controller.seatController.seats.addListener(_seatChangedListener!);
    }
  }

  /// Asks the provider (through the controller) for the token; a failure is asked again after each of [UTDAudioRoom.tokenRetryDelays], then
  /// the provider's own error is thrown. A final answer (a ban, a suspended project) is not asked again.
  Future<UTDTokenResponse> _tokenFromProvider(Future<UTDTokenResponse> Function() ask) async {
    final delays = UTDAudioRoom.tokenRetryDelays;
    for (var attempt = 0;; attempt++) {
      try {
        return await ask();
      } catch (e) {
        if (e is UTDBannedException || utdIsTerminalRefusal(e) || attempt >= delays.length || !mounted) rethrow;
        utdLog(() => '[UTDAudioRoom] tokenProvider failed (attempt ${attempt + 1}), asking again: $e');
        await Future<void>.delayed(delays[attempt]);
        // The room can be closed while the retry waits: do not ask the provider (the user's server) again for a screen that is gone.
        if (!mounted) rethrow;
      }
    }
  }

  Future<void> _connect() async {
    final mode = _controller.resolveMode(widget.layoutMode);
    final seatCount = mode.seatCount;
    UTDJoinTimeline.begin(widget.roomId);

    // Overlap two costs with the token round trip instead of paying them
    // serially after it: (a) DNS/TLS warm-up to the RTC edge remembered from
    // the last join, so the WSS dial resumes instead of a cold handshake, and
    // (b) teardown of a previous room on a room switch (connect() awaits it
    // before dialing). Both are no-ops on a plain first join.
    unawaited(UTDConnectionPrewarm.prewarmRtc());
    _controller.prepareConnect();

    try {
      final isHost = widget.userId == widget.roomOwnerId;
      // The app is the source of truth for roles: owner -> host, anyone in the app's admin list -> admin, everyone else -> audience. The
      // list is resolved BEFORE the token is asked for: [adminIds], else the sync [adminIdsNow] probe, else an awaited (bounded)
      // [adminIdsResolver]. This is the role the kit ASKS for; your server decides the role it mints (see [tokenProvider]).
      var adminIds = widget.adminIds;
      if (!isHost && adminIds.isEmpty && widget.adminIdsNow != null) {
        try {
          adminIds = widget.adminIdsNow!();
        } catch (_) {}
      }
      if (!isHost && !adminIds.contains(widget.userId) && widget.adminIdsResolver != null) {
        try {
          adminIds = await widget.adminIdsResolver!().timeout(const Duration(seconds: 5));
        } catch (e) {
          utdLog(() => '[UTDAudioRoom] adminIdsResolver failed/slow — joining with best-known role: $e');
        }
      }
      final role = isHost
          ? 'host'
          : adminIds.contains(widget.userId)
              ? 'admin'
              : 'audience';
      UTDJoinTimeline.mark('tokenReq');
      final seatParams = UTDAudioRoom.resolveTokenSeatParams(
        layoutMode: widget.layoutMode,
        isHost: isHost,
        modes: _controller.registeredModes,
      );
      // The per-user bearer reaches the in-room API clients through the controller (it adopts the answer).
      final tokenResponse = await _tokenFromProvider(
        () => _controller.requestToken(
          identity: widget.userId,
          roomName: widget.roomId,
          roomOwnerId: widget.roomOwnerId,
          role: role,
          name: widget.userName,
          seatCount: seatParams.seatCount,
          seatMode: seatParams.seatMode,
          hostSeat: seatParams.hostSeat,
          modeId: seatParams.modeId,
        ),
      );
      // The widget was removed while the token was on its way (the user left): no seat snapshot, no dial for a screen that is gone.
      if (!mounted) return;
      final url = tokenResponse.url;
      final token = tokenResponse.token;
      UTDJoinTimeline.mark('tokenResp');

      // Token issued → the user is not banned (a ban is a 403 on the token
      // POST, caught below). Show the real room body NOW and race a seat
      // snapshot against the RTC dial: the engine may embed the seat state in
      // the token response (zero extra round trips); otherwise primeSeats
      // fires GET /seats in parallel with connect(). Either way the grid shows
      // occupants roughly a full RTC establishment earlier than before.
      _controller.primeSeats(
        roomName: widget.roomId,
        seatCount: seatCount,
        snapshot: tokenResponse.seats,
      );
      if (mounted) {
        setState(() => _tokenReady = true);
      }

      await _controller.connect(
        url: url,
        token: token,
        seatCount: seatCount,
        enableMicOnJoin: widget.config.turnOnMicrophoneWhenJoining,
        useSpeaker: widget.config.useSpeakerWhenJoining,
        userAttributes: widget.config.userInRoomAttributes,
        roomName: widget.roomId,
      );
      // connect() also returns without a session when leave() cancelled the
      // join. That is not "connected": do not flip the UI or arm PiP for it.
      if (!_controller.isConnected) return;
      UTDJoinTimeline.mark('connected');
      _watchFirstAudio();

      if (mounted) {
        setState(() => _connected = true);
        widget.onConnectionChanged?.call(true);
        _listenSeatChanges();
        _controller.pip.armIfEnabled();
        if (isHost && widget.config.autoSeatHost) {
          // Marked on the join timeline (`hostSeatSent`, `hostSeatDone`): the host's seat is asked for the moment the room is connected, and the
          // time between the two marks is the engine's answer (a slow network shows up here, not as a slow kit).
          UTDJoinTimeline.mark('hostSeatSent');
          unawaited(_controller.autoSeatHost(widget.config.hostSeatIndex).whenComplete(() => UTDJoinTimeline.mark('hostSeatDone')));
        }
      }
    } on UTDTokenDeniedException catch (e, st) {
      // The app's server said "no, do not ask again": no ban dialog, no error screen, no retry (the provider is not asked again).
      utdLog(() => '[UTDAudioRoom] token denied: ${e.message}');
      UTDJoinTimeline.mark('failed');
      UTDJoinTimeline.flush();
      if (mounted) {
        widget.onConnectionChanged?.call(false);
        setState(() => _tokenReady = false);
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
      // Re-entry blocked: route through the controller's ban funnel so the
      // banned dialog + exit flow run (de-duplicated with other ban signals).
      if (mounted) {
        widget.onConnectionChanged?.call(false);
        _controller.notifyBannedFromToken();
        _reportCode(UTDErrorCode.userBanned);
      }
    } catch (e, st) {
      utdLog(() => '[UTDAudioRoom] connect failed: $e\n$st');
      UTDJoinTimeline.mark('failed');
      UTDJoinTimeline.flush();
      if (mounted) {
        widget.onConnectionChanged?.call(false);
        // Drop the token-ready body in BOTH branches: a dead, never-connected
        // room must not stay rendered (and interactive) after the RTC connect
        // failed — the skeleton returns until a retry re-issues a token.
        setState(() => _tokenReady = false);
        // Honor a host-supplied handler; otherwise fall back to the built-in error
        // view so a refusal (e.g. audio rooms not activated) is shown, not a spinner.
        _reportError(e);
        if (widget.onConnectError != null) {
          widget.onConnectError!(e, st);
        } else {
          setState(() => _connectError = e);
        }
      }
    }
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
    Navigator.of(context).popUntil(widget.config.exitPopUntil ?? (route) => route.isFirst);
    onClose?.call();
  }

  VoidCallback? _firstAudioListener;

  /// Join timeline: stamps the first moment someone is audibly speaking after
  /// connect (≈ "audio flowing" for the joiner) and prints the summary line.
  void _watchFirstAudio() {
    if (!UTDJoinTimeline.enabled || _firstAudioListener != null) return;
    if (_controller.activeSpeakers.value.isNotEmpty) {
      UTDJoinTimeline.finish();
      return;
    }
    _firstAudioListener = () {
      if (_controller.activeSpeakers.value.isEmpty) return;
      UTDJoinTimeline.finish();
      final l = _firstAudioListener;
      _firstAudioListener = null;
      if (l != null) _controller.activeSpeakers.removeListener(l);
    };
    _controller.activeSpeakers.addListener(_firstAudioListener!);
  }

  void _notifyControllerReady() {
    final controller = _controller;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted && identical(controller, _controller)) widget.onControllerReady?.call(controller);
    });
  }

  @override
  void didUpdateWidget(covariant UTDAudioRoom oldWidget) {
    super.didUpdateWidget(oldWidget);
    // Keep the published layout in step if the host app swaps in a new config.
    if (widget.config.theme != oldWidget.config.theme) _controller.dialogTheme = widget.config.theme;
    if (widget.config.foregroundService != oldWidget.config.foregroundService) {
      _controller.roomManager.session.foreground.config = widget.config.foregroundService;
    }
    final requestPermission = widget.config.requestPermission;
    final previous = oldWidget.config.requestPermission;
    if (requestPermission != previous) {
      final seats = _controller.seatController;
      if (requestPermission != null) {
        seats.requestPermission = requestPermission;
      } else if (identical(seats.requestPermission, previous)) {
        // The config dropped the requester it had set; one the app set on the controller itself is left alone.
        seats.requestPermission = null;
      }
    }
    if (widget.config.seatLayout != oldWidget.config.seatLayout) {
      UTDSeatLayout.active = widget.config.seatLayout;
    }
  }

  @override
  void dispose() {
    UTDJoinTimeline.flush();
    if (_seatChangedListener != null) {
      _controller.seatController.seats.removeListener(_seatChangedListener!);
    }
    if (_firstAudioListener != null) {
      _controller.activeSpeakers.removeListener(_firstAudioListener!);
      _firstAudioListener = null;
    }
    if (!_controller.minimize.isMinimizing) {
      _controller.dispose();
    }
    super.dispose();
  }

  /// A page-level slot, rebuilt whenever the members or the seats change so its data (counts, the local member's attributes) is live.
  Widget? _pageSlot(BuildContext context, UTDPageSlotBuilder? builder) {
    if (builder == null) return null;
    return _PageSlotHost(controller: _controller, roomId: widget.roomId, builder: builder);
  }

  @override
  Widget build(BuildContext context) {
    // The scope the default sheets (member list, invitations, bans) and the member slot read their theme, strings and slots from.
    return UTDRoomScope(
      theme: widget.config.theme,
      strings: widget.config.resolveStrings(context),
      controller: _controller,
      showSeatNames: widget.config.showSeatNames,
      hostSeatIndex: widget.config.hostSeatIndex,
      roomOwnerId: widget.roomOwnerId,
      slots: widget.config.slots,
      showMusicModeButton: widget.config.showMusicModeButton,
      memberMenuItems: widget.config.memberMenuItems,
      exitPopUntil: widget.config.exitPopUntil,
      musicFilePicker: widget.config.musicFilePicker,
      musicSheetBuilder: widget.config.musicSheetBuilder,
      // A context UNDER the scope: a sheet the room opens (the seat sheet) reads the scope from the context it is shown from.
      child: Builder(builder: (scoped) {
        _scopedContext = scoped;
        return _buildRoom(scoped);
      }),
    );
  }

  BuildContext? _scopedContext;

  Widget _buildRoom(BuildContext context) {
    return ValueListenableBuilder<bool>(
      valueListenable: _controller.pip.isInPip,
      builder:
          (context, inPip, child) =>
              inPip ? UTDPipView(controller: _controller) : child!,
      // The system back button opens the exit sheet instead of leaving at once (only with the default header: an app with its own header
      // owns the back button).
      child: PopScope(
        canPop: widget.config.headerWidget != null,
        onPopInvokedWithResult: (didPop, _) {
          // An app with its own header owns the back button: its own PopScope (canPop: false) around the room also lands here with
          // didPop == false, and the kit's sheet must not open over the app's own drawer.
          if (!didPop && widget.config.headerWidget == null) {
            UTDDefaultRoomHeader.showExitSheet(_scopedContext ?? context, _controller, enableMinimize: widget.config.enableMinimize);
          }
        },
        child: AnnotatedRegion<SystemUiOverlayStyle>(
        value: _systemOverlayFor(widget.config.theme),
        child: Scaffold(
        resizeToAvoidBottomInset: false,
        // The room theme's background, unless the app paints its own: the default content is white, so a page left to the app's
        // theme (a light one) would show white seats on white (4.0.5; the option existed and painted nothing before).
        backgroundColor:
            (widget.config.useDefaultBackground && widget.config.backgroundWidget == null) ? widget.config.theme.background : null,
        body: Stack(
          children: [
            // Layer 0: the theme's gradient (the default, when the app paints no background of its own)
            if (widget.config.useDefaultBackground && widget.config.backgroundWidget == null && widget.config.theme.backgroundGradient != null)
              Positioned.fill(
                child: DecoratedBox(
                  decoration: BoxDecoration(
                    gradient: LinearGradient(
                      begin: Alignment.topCenter,
                      end: Alignment.bottomCenter,
                      colors: widget.config.theme.backgroundGradient!,
                    ),
                  ),
                ),
              ),
            // Layer 1: Static background
            if (widget.config.backgroundWidget != null)
              Positioned.fill(child: widget.config.backgroundWidget!),
            // Layer 1a: the app's page-back slot
            if (_pageSlot(context, widget.config.pageBackBuilder) case final back?) Positioned.fill(child: back),

            // Layer 1b: Mode-specific background
            if (_showRoomBody)
              Positioned.fill(
                child: ValueListenableBuilder<UTDRoomMode>(
                  valueListenable: _controller.currentMode,
                  builder: (ctx, mode, _) {
                    if (mode.backgroundBuilder != null) {
                      return mode.backgroundBuilder!(ctx);
                    }
                    return const SizedBox.shrink();
                  },
                ),
              ),

            // Layer 2: Main Column. Until the TOKEN resolves, the room body is
            // replaced by a skeleton so users about to be rejected (banned — a
            // 403 on the token POST) never see room content. Once the token is
            // issued the real body renders immediately (seats fed by the REST
            // snapshot racing the RTC dial); a subsequent connect failure swaps
            // it for the error view (checked first, below). The header and
            // foreground (Layer 3) stay so room info and the exit affordance
            // remain available throughout.
            Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                if (widget.config.headerWidget != null)
                  widget.config.headerWidget!
                else
                  // The default header: room capsule, member count, minimize and exit (it holds the top safe area itself).
                  UTDDefaultRoomHeader(
                    controller: _controller,
                    enableMinimize: widget.config.enableMinimize,
                    roomId: widget.roomId,
                    roomTitle: widget.roomTitle,
                    roomAvatarUrl: widget.roomAvatarUrl,
                  ),
                if (widget.config.headerWidget == null) const SizedBox(height: 8),
                if (_connectError != null)
                  Expanded(
                    child: UTDConnectErrorView(
                      theme: widget.config.theme,
                      strings: widget.config.resolveStrings(),
                      onRetry: _retry,
                      onExit: _exitOnError,
                      error: _connectError,
                    ),
                  )
                else if (_showRoomBody) ...[
                  _buildSeats(),
                  if (widget.config.effectiveSectionWidget != null)
                    widget.config.effectiveSectionWidget!,
                  if (_pageSlot(context, widget.config.emptyAreaBuilder) case final area?) area,
                  Expanded(
                    child:
                        widget.config.messagesWidget ??
                        UTDDefaultMessageList(
                          chatController: _controller.chatController,
                          messageBuilder: widget.config.messageBuilder,
                          onMessageLongPress: widget.config.onMessageLongPress,
                          memberOf: _controller.memberData,
                          localIdentity: _controller.localIdentity,
                        ),
                  ),
                  widget.config.controlsBarWidget ??
                      (widget.config.showControlsBar
                          // Above the system navigation bar: the page is drawn edge to edge (4.0.5).
                          ? SafeArea(
                            top: false,
                            child: UTDDefaultControlsBar(
                              controller: _controller,
                              enableMinimize: widget.config.enableMinimize,
                              showLabels: widget.config.showControlLabels,
                              extraActions: widget.config.extraActions,
                            ),
                          )
                          : const SizedBox()),
                ] else
                  Expanded(child: _buildConnectingSkeleton(context)),
              ],
            ),

            // Layer 3: Foreground
            if (widget.config.foregroundWidget != null)
              Positioned.fill(child: widget.config.foregroundWidget!),
            // Layer 3a: the app's page-front slot
            if (_pageSlot(context, widget.config.pageFrontBuilder) case final front?) Positioned.fill(child: front),
          ],
        ),
        ),
        ),
      ),
    );
  }

  /// Pre-connect skeleton: greyed placeholder seat circles laid out exactly
  /// like the real grid ([widget.layoutMode] is known at build) plus an empty
  /// chat area, so the room shape appears instantly instead of a bare spinner.
  /// Placeholders only — NO real seat/chat data renders before connect, so a
  /// user about to be rejected (banned) still never sees room content.
  Widget _buildConnectingSkeleton(BuildContext context) {
    final mode = _controller.resolveMode(widget.layoutMode);
    // sizeOf (not MediaQuery.of): a full-MediaQuery dependency would rebuild
    // this subtree on every keyboard-inset animation frame.
    final seatSize = mode.computeSeatSize(MediaQuery.sizeOf(context).width);
    return _ConnectingSkeleton(rows: mode.rows, seatSize: seatSize);
  }

  Widget _buildSeats() {
    return ValueListenableBuilder<UTDRoomMode>(
      valueListenable: _controller.currentMode,
      builder: (context, mode, _) {
        return ValueListenableBuilder<List<SeatState>>(
          valueListenable: _controller.seatController.seats,
          builder: (_, seats, __) {
            // sizeOf (not MediaQuery.of): a full-MediaQuery dependency would
            // rebuild the whole seats subtree — including the jsonDecode role
            // getter it used to call — on every keyboard-inset frame.
            final seatSize = mode.computeSeatSize(
              MediaQuery.sizeOf(context).width,
            );

            // App-provided container/seat builders render seats whose widgets
            // self-listen to activeSpeakers (e.g. the speaking glow). Wrapping
            // them in a VLB(activeSpeakers) here would rebuild the ENTIRE grid on
            // every speaking transition; instead let each seat rebuild itself.
            // Only the built-in UTDSeatGrid path (below) needs activeSpeakers.
            // ignore: deprecated_member_use_from_same_package
            if (widget.containerBuilder != null) {
              // ignore: deprecated_member_use_from_same_package
              return widget.containerBuilder!(
                seats,
                (i) => _seatAt(i, seats, seatSize),
              );
            }

            if (mode.containerBuilder != null) {
              return mode.containerBuilder!(
                seats,
                (i) => _seatAt(i, seats, seatSize),
              );
            }

            // Roles come from the controller's cached notifier (updated only
            // when participants/roles actually change), NOT the
            // participantRoles getter — the getter jsonDecodes every
            // participant's metadata and would run on every speaker
            // transition.
            return ValueListenableBuilder<Map<String, String>>(
              valueListenable: _controller.participantRolesNotifier,
              builder: (_, roles, __) {
                return ValueListenableBuilder<Set<String>>(
                  valueListenable: _controller.activeSpeakers,
                  builder: (_, speakers, __) {
                    // The badge follows the muted set as it changes: it is listened to here, not read once.
                    return ValueListenableBuilder<Set<String>>(
                      valueListenable: _controller.mutedParticipants,
                      builder: (_, muted, __) => UTDSeatGrid(
                      rows: mode.rows,
                      seatSize: seatSize,
                      seats: seats,
                      activeSpeakers: speakers,
                      participantRoles: roles,
                      onSeatTap: _seatTapped,
                      theme: widget.config.theme,
                      showName: widget.config.showSeatNames,
                      hostSeatIndex: widget.config.hostSeatIndex,
                      mutedParticipants: muted,
                      seatBuilder: widget.config.seatBuilder,
                      avatarBuilder: widget.config.avatarBuilder,
                      emptySeatBuilder: widget.config.emptySeatBuilder,
                      lockedSeatBuilder: widget.config.lockedSeatBuilder,
                      slots: widget.config.slots,
                    ),
                    );
                  },
                );
              },
            );
          },
        );
      },
    );
  }

  /// Status bar and navigation bar icons follow the room theme (a dark room needs light icons), bars transparent over the page.
  static SystemUiOverlayStyle _systemOverlayFor(UTDRoomTheme theme) {
    final dark = theme.brightness == Brightness.dark;
    return (dark ? SystemUiOverlayStyle.light : SystemUiOverlayStyle.dark).copyWith(
      statusBarColor: Colors.transparent,
      systemNavigationBarColor: Colors.transparent,
      systemNavigationBarDividerColor: Colors.transparent,
    );
  }

  /// A tap on a seat: the app's [UTDAudioRoom.onSeatTap] when it gave one, else the kit's own seat sheet (take, leave, moderation).
  void _seatTapped(int index, SeatState seat) {
    final custom = widget.onSeatTap;
    if (custom != null) {
      custom(index, seat);
      return;
    }
    unawaited(UTDSeatActionSheet.show(_scopedContext ?? context, controller: _controller, index: index, seat: seat));
  }

  Widget _seatAt(int i, List<SeatState> seats, double size) {
    final seat = i < seats.length ? seats[i] : SeatState(index: i);
    return ValueListenableBuilder<Set<String>>(
      valueListenable: _controller.mutedParticipants,
      builder: (_, muted, __) => UTDSeatWidget(
      seat: seat,
      size: size,
      onTap: () => _seatTapped(i, seat),
      theme: widget.config.theme,
      showName: widget.config.showSeatNames,
      isHostSeat: i == widget.config.hostSeatIndex,
      isMutedLive: seat.occupantUserId != null && muted.contains(seat.occupantUserId),
      seatBuilder: widget.config.seatBuilder,
      avatarBuilder: widget.config.avatarBuilder,
      emptySeatBuilder: widget.config.emptySeatBuilder,
      lockedSeatBuilder: widget.config.lockedSeatBuilder,
      slots: widget.config.slots,
      ),
    );
  }
}

/// Pre-connect skeleton whose placeholder seats gently "breathe" so the join
/// state clearly reads as loading rather than frozen. A SINGLE shared
/// AnimationController drives every circle's opacity (never one per tile), and
/// the whole widget — controller included — is torn down the instant the real
/// room body replaces it, so there is no steady-state cost after connect.
/// Honors reduce-motion (renders a static skeleton).
class _ConnectingSkeleton extends StatefulWidget {
  final List<List<int>> rows;
  final double seatSize;

  const _ConnectingSkeleton({required this.rows, required this.seatSize});

  @override
  State<_ConnectingSkeleton> createState() => _ConnectingSkeletonState();
}

class _ConnectingSkeletonState extends State<_ConnectingSkeleton>
    with SingleTickerProviderStateMixin {
  late final AnimationController _controller = AnimationController(
    vsync: this,
    duration: const Duration(milliseconds: 1200),
  )..repeat(reverse: true);

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final bool reduceMotion =
        MediaQuery.maybeDisableAnimationsOf(context) ?? false;
    final Widget grid = Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (int r = 0; r < widget.rows.length; r++)
          Row(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              for (final _ in widget.rows[r])
                Padding(
                  padding: const EdgeInsets.all(6),
                  // A small per-row phase offset so the grid breathes
                  // top-to-bottom instead of all at once.
                  child: _SkeletonCircle(
                    controller: _controller,
                    size: widget.seatSize,
                    phase: r * 0.15,
                    animate: !reduceMotion,
                  ),
                ),
            ],
          ),
        const Expanded(child: SizedBox.shrink()),
      ],
    );
    return RepaintBoundary(child: grid);
  }
}

class _SkeletonCircle extends StatelessWidget {
  final AnimationController controller;
  final double size;
  final double phase;
  final bool animate;

  const _SkeletonCircle({
    required this.controller,
    required this.size,
    required this.phase,
    required this.animate,
  });

  @override
  Widget build(BuildContext context) {
    // The placeholder seats take the room theme (never a fixed white, which vanishes on a light page).
    final theme = UTDRoomScope.maybeOf(context)?.theme ?? const UTDRoomTheme();
    Widget circle(double opacity) => Opacity(
      opacity: opacity,
      child: Container(
        width: size,
        height: size,
        decoration: BoxDecoration(shape: BoxShape.circle, color: theme.seatEmptyFill, border: Border.all(color: theme.outline, width: 1)),
      ),
    );
    if (!animate) return circle(0.8);
    return AnimatedBuilder(
      animation: controller,
      builder: (context, _) {
        // Wrap the shared 0..1 clock by the row phase, fold to a triangle so it eases 0.6 <-> 1.0 smoothly.
        final t = (controller.value + phase) % 1.0;
        final tri = t < 0.5 ? t * 2 : (1 - t) * 2;
        return circle(0.6 + 0.4 * tri);
      },
    );
  }
}

/// Hosts one page-level slot and keeps its [UTDPageSlotData] current: it rebuilds on every change of the member list or the seats.
class _PageSlotHost extends StatelessWidget {
  const _PageSlotHost({required this.controller, required this.roomId, required this.builder});

  final UTDRoomController controller;
  final String roomId;
  final UTDPageSlotBuilder builder;

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<List<SeatState>>(
      valueListenable: controller.seatController.seats,
      builder: (context, seats, _) => StreamBuilder<List<UTDParticipant>>(
        stream: controller.participantsStream,
        initialData: controller.participants,
        builder: (context, members) {
          final local = controller.localIdentity;
          final data = UTDPageSlotData(
            local: local == null ? null : controller.memberData(local),
            memberCount: (members.data ?? const <UTDParticipant>[]).length,
            seatedCount: seats.where((s) => s.isOccupied).length,
            seatCount: seats.length,
            roomId: roomId,
          );
          return builder(context, data) ?? const SizedBox.shrink();
        },
      ),
    );
  }
}
