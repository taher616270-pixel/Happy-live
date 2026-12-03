import 'package:general/src/features/live/live_assets.dart';
import 'package:general/src/features/live/live_looks.dart';
import 'package:general/src/features/live/live_strings.dart';
import 'dart:async';

import 'package:general/src/core/index.dart';
import 'package:general/src/features/live/api.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/live/presentation/component/messages/messages_button/live_input_board.dart';
import 'package:general/src/features/live/presentation/widgets/live_share_sheet.dart';
import 'package:utd_live_room_kit/utd_live_room_kit.dart' as live;

import 'live_control_button.dart';
import 'live_gift_button.dart';
import 'live_more_sheet.dart';
import 'package:general/src/features/live/engine/live_admin_permissions.dart';

/// The live room's bottom bar, styled like the audio room's [ButtomBarWidget]
/// (input pill + translucent circle buttons + the same SVGA gift icon).
///
/// Layout: input pill, mic, camera, requests (host/admin: pending queue with
/// badge — audience: apply-to-speak), gift, more. The "more" sheet keeps only
/// speaker / flip camera / beauty. The controller comes from
/// [live.UTDRoomScope] (the bar is rendered inside the kit's scope).
class LiveControlsBar extends StatefulWidget {
  const LiveControlsBar({super.key});

  @override
  State<LiveControlsBar> createState() => _LiveControlsBarState();
}

class _LiveControlsBarState extends State<LiveControlsBar> {
  live.UTDRoomController? _c;
  StreamSubscription<live.UTDRoleChangeEvent>? _roleSub;

  /// The PK battle notifier the bar is currently following, or null when the
  /// controller has no PK controller yet. [live.UTDRoomController.pkController]
  /// is created during connect and replaced on reconnect, so the binding is
  /// re-checked on every build rather than taken once.
  ValueNotifier<live.UTDPkBattle?>? _battle;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_c != null) return;
    final c = live.UTDRoomScope.of(context).controller;
    _c = c;
    // Role has no ValueNotifier; rebuild when the local user's role changes so
    // the host/admin requests button appears/disappears.
    _roleSub = c.roleChangeStream.listen((e) {
      if (!mounted) return;
      if (e.identity == c.localIdentity) setState(() {});
    });
  }

  @override
  void dispose() {
    _roleSub?.cancel();
    _battle?.removeListener(_onBattleChanged);
    super.dispose();
  }

  void _bindBattle(live.UTDRoomController c) {
    final next = c.pkController?.battle;
    if (identical(next, _battle)) return;
    _battle?.removeListener(_onBattleChanged);
    _battle = next;
    _battle?.addListener(_onBattleChanged);
  }

  void _onBattleChanged() {
    if (mounted) setState(() {});
  }

  /// A battle is touching this room right now.
  ///
  /// Terminal statuses (ended / rejected / cancelled / expired) ride the same
  /// notifier and are NOT a battle — the stage is the host's again, so what
  /// was hidden has to come back on its own. `inviting` IS one: the engine
  /// answers within seconds and a guest pulled up in that window lands on a
  /// stage that is about to split. Same reading as the PK sheet's (#50).
  bool get _inBattle => _battle?.value?.status.isLive ?? false;

  @override
  Widget build(BuildContext context) {
    final scope = live.UTDRoomScope.of(context);
    final c = _c ?? scope.controller;
    final theme = scope.theme;
    final media = c.mediaController;
    _bindBattle(c);

    return Padding(
      padding: EdgeInsets.symmetric(horizontal: _sidePadding, vertical: AppSpace.sm.h),
      child: AnimatedBuilder(
        animation: c.seatController.seats,
        builder: (context, _) {
          // VIEWER bar (not the host, not on stage): no "more" sheet — a
          // chat pill with a visible "اكتب هنا" hint takes the start side,
          // and a tight corner group: speaker / request-to-speak / gift box
          // (gift outermost in the corner). Owner spec 2026-06-11.
          final isViewer = !c.isLocalHost && c.localSeatIndex < 0;
          if (isViewer) {
            return Row(
              children: [
                Expanded(child: _typeHerePill(context)),
                AppSpace.md.wBox,
                // Share moved down from the header next to the other action
                // buttons (owner 2026-06-12).
                LiveControlButton(
                  icon: Icons.share,
                  onTap: () => LiveShareSheet.open(context),
                ),
                AppSpace.sm.wBox,
                ValueListenableBuilder<bool>(
                  valueListenable: media.isSpeakerOn,
                  builder: (_, on, __) => LiveControlButton(
                    icon: on ? Icons.volume_up : Icons.volume_off,
                    iconColor: on ? null : theme.danger,
                    onTap: media.toggleSpeaker,
                  ),
                ),
                AppSpace.sm.wBox,
                _requestsButton(c, scope.strings),
                AppSpace.sm.wBox,
                ..._placeButtons(context),
                const LiveGiftButton(),
              ],
            );
          }
          return _stageBar(context, c, theme, media);
        },
      ),
    );
  }

  /// What the stage bar needs for the buttons to keep a 44px tap area: six buttons of 44 and a pill of 48 (the standard host's bar).
  static const double _buttonTap = 44, _pillMin = 48, _standardButtons = 6;

  /// The bar's side padding; it gives way below 320 + a little so the six buttons still get their 44px.
  double get _sidePadding {
    final room = ScreenUtil().screenWidth - (_standardButtons * _buttonTap + _pillMin);
    return room >= 2 * AppSpace.sm.w ? AppSpace.sm.w : (room / 2).clamp(0.0, AppSpace.sm.w);
  }

  /// The stage bar's pill: 18% of the screen at most, 48 at least; it makes room for the buttons only down to that minimum.
  double get _stagePillWidth {
    final w = ScreenUtil().screenWidth;
    final room = w - 2 * _sidePadding - _standardButtons * _buttonTap;
    return (w * 0.18 < room ? w * 0.18 : room).clamp(_pillMin, double.infinity);
  }

  /// Host / on-stage layout — the original full bar (mic, camera, more…).
  Widget _stageBar(
    BuildContext context,
    live.UTDRoomController c,
    live.UTDRoomTheme theme,
    live.UTDMediaController media,
  ) {
    final scope = live.UTDRoomScope.of(context);
    // A button that is not shown is not in the Row at all: a hidden one inside a Flexible would still take its share of the room.
    return AnimatedBuilder(
      animation: Listenable.merge([media.canPublish, c.seatController.seats, c.seatController.seatMode]),
      builder: (_, __) {
        // Mic + camera: only while actually ON STAGE (the host, or a guest
        // holding a seat). canPublish alone is wrong — the engine keeps the
        // publish permission after the host kicks a guest off the stage, so
        // the kicked guest kept guest controls instead of reverting to the
        // audience request-to-speak flow.
        final onStage = c.isLocalHost || c.localSeatIndex >= 0;
        final publishing = media.canPublish.value && onStage;
        // The kit-button ones adapt to their slot themselves ([LiveControlButton]); the others (the gift, what an add-on brings) are scaled whole.
        final buttons = <Widget>[
          if (publishing)
            _own(ValueListenableBuilder<bool>(
              valueListenable: media.isMicEnabled,
              builder: (_, on, __) => LiveControlButton(
                icon: on ? Icons.mic : Icons.mic_off,
                filled: on ? null : AppRole.dangerFill,
                onTap: media.toggleMicrophone,
              ),
            )),
          if (publishing)
            _own(AnimatedBuilder(
              animation: Listenable.merge([media.isCameraEnabled, media.isPreviewing]),
              builder: (_, __) {
                // Camera is "on" when published OR while in the host's
                // pre-live preview (the camera is actually running then), so
                // the button is honest the moment the host enters.
                final on = media.isCameraEnabled.value || media.isPreviewing.value;
                return LiveControlButton(
                  icon: on ? Icons.videocam : Icons.videocam_off,
                  filled: on ? null : AppRole.dangerFill,
                  onTap: () => _toggleCamera(c),
                );
              },
            )),
          _own(ValueListenableBuilder<bool>(
            valueListenable: media.isSpeakerOn,
            builder: (_, on, __) => LiveControlButton(
              icon: on ? Icons.volume_up : Icons.volume_off,
              iconColor: on ? null : theme.danger,
              onTap: media.toggleSpeaker,
            ),
          )),
          if (_requestsShown(c)) _own(_requestsButton(c, scope.strings)),
          _own(const LiveGiftButton()),
          for (final e in liveControlSlot.visible())
            ..._nonEmpty(e.builder(
              context,
              LiveControlContext(controller: c, isHost: c.isLocalHost),
            )),
          // The (...) sheet now always has content for everyone on stage —
          // share lives inside it (owner 2026-06-12), on top of the host/admin
          // entries and the camera entries (flip/beauty) when the camera is on.
          _own(LiveControlButton(
            icon: Icons.more_horiz,
            onTap: () => LiveMoreSheet.show(context),
          )),
        ];
        // The pill is 18% of the screen at most; each shown button shares the rest and shrinks (never past its own size) when the share is
        // smaller than it: a fixed 18% pill overflowed the bar by 7.6px at 360, and a pill that only gave way shrank to 19px at 320.
        return Row(
          mainAxisAlignment: MainAxisAlignment.spaceAround,
          children: [
            _inputPill(context, width: _stagePillWidth),
            ...buttons,
          ],
        );
      },
    );
  }

  Widget _own(Widget b) => Flexible(child: b);

  Widget _scaled(Widget b) => Flexible(child: FittedBox(fit: BoxFit.scaleDown, child: b));

  /// An add-on's button, or nothing when it answered with the empty widget (the PK entry does when the user is not the host): an empty slot takes no room.
  Iterable<Widget> _nonEmpty(Widget w) {
    final empty = w is SizedBox && w.child == null && (w.width ?? 0) == 0 && (w.height ?? 0) == 0;
    return empty ? const [] : [w is LiveControlButton ? _own(w) : _scaled(w)];
  }

  /// Whether the requests button exists now. The ONE place for the conditions: [_requestsButton] draws only when this holds, and the stage bar leaves
  /// the slot out of its Row when it does not.
  ///
  /// No stage invites while a battle is on. During a battle the stage IS the two hosts' panes — there is no tile to bring anyone up onto, so both sides
  /// of this button (the host/admin queue and the audience's apply-to-speak) offer an action that either does nothing or produces a state the split
  /// screen cannot render. Owner 2026-09-21: «مش منطقي أطلّع ناس على المسرح وأنا في معركة» (#52).
  ///
  /// The rest of the bar was measured against the same question and stays: chat / mic / camera / speaker are what a battling host works with, the gift
  /// button is how the battle is SCORED, the PK icon is the only way out of a battle in this build (#50 — the kit's End control lives on the kit's own
  /// bar, which this app replaces), and the (…) sheet holds stream settings / admins / music / share / flip camera / beauty, none of which conflict
  /// with a battle.
  bool _requestsShown(live.UTDRoomController c) {
    if (_inBattle) return false;
    // Granular gate: an admin without "manage requests" gets no queue.
    if (c.isHostOrAdmin) return c.isLocalHost || LiveAdminPermissions.iCan(LiveAdminPermissions.manageRequests);
    // The audience: only in request mode and while off-stage.
    return c.seatController.seatMode.value == 'request' && c.localSeatIndex < 0;
  }

  /// The buttons other features put in the bar by key ([liveControlButtonsPlace]), each followed by a gap.
  List<Widget> _placeButtons(BuildContext context) => [
        for (final e in Places.entries(liveControlButtonsPlace))
          if (e.get<Widget Function(BuildContext)>('builder') case final build?) ...[build(context), AppSpace.sm.wBox],
      ];

  /// Viewer chat pill: the chat icon with a visible "اكتب هنا" hint area, so
  /// it's obvious tapping it opens the keyboard.
  Widget _typeHerePill(BuildContext context) {
    return LiveControlsLookBuilder(builder: (context, look) => InkWell(
      onTap: () => Navigator.of(context).push(LiveInRoomMessageInputBoard()),
      child: Container(
        key: const ValueKey('live_bar_pill'),
        height: 38.h,
        padding: context.paddingSymmetric(horizontal: AppSpace.sm),
        decoration: BoxDecoration(
          color: AppRole.coverScrimStrong, // black at 55%, like the bar's discs: the pill reads over a bright video
          borderRadius: BorderRadius.circular(AppRadius.sheet.r),
        ),
        child: Row(
          children: [
            if (look.pictureIcons)
              Image.asset(
                LiveAssets.chatIcon,
                width: 28.w,
                height: 28.h,
                fit: BoxFit.cover,
              )
            else
              Icon(Icons.chat_bubble_outline,
                  color: AppRole.onDark, size: 20.sp),
            AppSpace.sm.wBox,
            Expanded(
              child: TextWidget(
                LiveStrings.typeHereHint.tr(),
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: context.bodySmall.colorExt(
                  AppRole.onDark.withValues(alpha: 0.8),
                ),
              ),
            ),
          ],
        ),
      ),
    ));
  }

  /// The audio room's "send message" pill (white 20% rounded container), wired
  /// to the live input board.
  Widget _inputPill(BuildContext context, {double? width}) {
    final pillWidth = width ?? ScreenUtil().screenWidth * 0.18;
    return LiveControlsLookBuilder(builder: (context, look) => InkWell(
      onTap: () => Navigator.of(context).push(LiveInRoomMessageInputBoard()),
      child: look.pictureIcons
          ? Image.asset(
              LiveAssets.chatIcon,
              width: 36.w,
              height: 36.h,
              fit: BoxFit.cover,
            )
          : Container(
              key: const ValueKey('live_bar_pill'),
              padding: context.paddingOnly(start: AppSpace.xs),
              decoration: BoxDecoration(
                color: AppRole.coverScrimStrong, // black at 55%, like the bar's discs: the pill reads over a bright video
                borderRadius: BorderRadius.circular(AppRadius.sheet.r),
              ),
              width: pillWidth,
              height: 30,
              // narrower than 64 the hint has no room to be read: the chat icon alone, like the viewer's pill
              child: pillWidth < 64
                  ? Center(child: Icon(Icons.chat_bubble_outline, color: AppRole.onDark, size: 18))
                  : Row(
                children: [
                  AppSpace.md.wBox,
                  Expanded(
                    child: TextWidget(
                      LiveStrings.sendMessage.tr(),
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: context.bodySmall.colorExt(AppRole.onDark),
                    ),
                  ),
                ],
              ),
            ),
    ));
  }

  /// Standalone requests button (was inside the "more" sheet): host/admin get
  /// the pending speaker-request queue with a badge; the audience gets
  /// apply-to-speak / cancel (only in request mode while off-stage).
  Widget _requestsButton(live.UTDRoomController c, live.UTDRoomStrings strings) {
    final seats = c.seatController;
    return ListenableBuilder(
      // the seats are listened to by the bar around this button (build): a seat change rebuilds all of it, so it is not listened to twice
      listenable: Listenable.merge([seats.seatMode, seats.pendingRequests]),
      builder: (_, __) {
        if (!_requestsShown(c)) return const SizedBox.shrink();
        final requests = seats.pendingRequests.value;
        if (c.isHostOrAdmin) {
          return LiveControlButton(
            // A co-host/guest icon, not a raised hand — the queue is "people
            // who want to JOIN the stage" (owner report 2026-06-11).
            icon: Icons.person_add_alt_1,
            badgeCount: requests.length,
            onTap: () => live.UTDRequestQueueSheet.show(context, controller: c),
          );
        }
        final me = c.localIdentity;
        final requested = me != null && requests.any((r) => r.identity == me);
        return LiveControlButton(
          // Same guest icon as the host's queue button (both
          // perspectives, owner spec); hourglass while pending.
          icon: requested ? Icons.hourglass_top : Icons.person_add_alt_1,
          onTap: () async {
            // Both calls hit the engine on the per-user bearer and both
            // report failure by value, never by throwing — discarding
            // it turned a rejected request (401 dead bearer, 403, room
            // gone) into a button that does nothing at all.
            final ok = requested ? await c.cancelSpeakerRequest() : await c.requestToSpeak() != null;
            if (ok) return;
            final ctx = navKey.currentContext;
            if (ctx == null) return;
            AppToast.error(ctx, StringManager.someThingWentWrong.tr());
          },
        );
      },
    );
  }

  /// Camera toggle aware of the host's pre-live preview: tapping while
  /// previewing stops the preview; tapping pre-live (host, not yet "Go Live")
  /// with no preview restarts one; otherwise it toggles the published camera
  /// (live host / guests).
  void _toggleCamera(live.UTDRoomController c) {
    final media = c.mediaController;
    if (media.isPreviewing.value) {
      media.stopPreview();
    } else if (c.isLocalHost && media.liveStartedAt.value == null) {
      media.startPreview();
    } else {
      media.toggleCamera();
    }
  }
}
