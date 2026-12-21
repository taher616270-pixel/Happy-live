import 'dart:async';

import 'package:flutter/material.dart';

import '../controller/utd_room_controller.dart';
import '../models/participant_model.dart';
import '../models/pk_battle_model.dart';
import '../models/role_model.dart';
import '../models/seat_model.dart';
import '../theme/utd_room_scope.dart';
import '../theme/utd_room_strings.dart';
import '../theme/utd_room_theme.dart';
import 'message_input_sheet.dart';
import 'sheets/member_list_sheet.dart';
import 'sheets/pk_battle_sheet.dart';
import 'sheets/request_queue_sheet.dart';

/// The package's built-in role-aware controls bar (used when the consumer does
/// not supply `controlsBarWidget`).
///
/// - Everyone: chat, speaker toggle, and mic toggle (when publish is allowed).
/// - Audience in `request` seat mode: apply-to-speak / cancel-request.
/// - Host/admin: member list + speak-request queue (with a pending-count badge).
/// - The host BEFORE Go Live (4.3.1): the preparation buttons only (microphone, camera, flip, effects). No chat, speaker, people or
///   requests: there is nobody in the live yet.
///
/// Rebuilds are scoped: reactive notifiers drive [ValueListenableBuilder]s, and
/// role changes (which have no notifier) are caught via `roleChangeStream` /
/// `participantsStream`. It deliberately does NOT listen to the 300ms
/// `activeSpeakers` poll.
class UTDDefaultControlsBar extends StatefulWidget {
  final UTDRoomController controller;

  /// Opens the app's beauty/filters picker (see
  /// `UTDLiveRoomConfig.onEffectsTap`). Non-null adds a sparkle button for
  /// publishing users.
  final void Function(BuildContext context)? onEffectsTap;

  const UTDDefaultControlsBar(
      {super.key, required this.controller, this.onEffectsTap});

  @override
  State<UTDDefaultControlsBar> createState() => _UTDDefaultControlsBarState();
}

class _UTDDefaultControlsBarState extends State<UTDDefaultControlsBar> {
  StreamSubscription<UTDRoleChangeEvent>? _roleSub;
  StreamSubscription<List<UTDParticipant>>? _participantsSub;

  UTDRoomController get _c => widget.controller;

  @override
  void initState() {
    super.initState();
    // Role has no ValueNotifier; rebuild when the local user's role changes or
    // when participant metadata (which carries role) updates.
    _roleSub = _c.roleChangeStream.listen((e) {
      if (!mounted) return;
      if (e.identity == _c.localIdentity) setState(() {});
    });
    _participantsSub = _c.participantsStream.listen((_) {
      if (mounted) setState(() {});
    });
  }

  @override
  void dispose() {
    _roleSub?.cancel();
    _participantsSub?.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final scope = UTDRoomScope.maybeOf(context);
    final theme = scope?.theme ?? const UTDRoomTheme();
    final strings = scope?.strings ?? UTDRoomStrings.en();
    final isHostOrAdmin = _c.isHostOrAdmin;

    return ValueListenableBuilder<bool>(
      valueListenable: _c.mediaController.isPreLive,
      builder: (_, preLive, __) => preLive ? _preLiveBar(theme) : _liveBar(theme, strings, isHostOrAdmin),
    );
  }

  /// The pre-live preparation row: what the host can still change before going live, and nothing about a room that is not open yet.
  Widget _preLiveBar(UTDRoomTheme theme) {
    final media = _c.mediaController;
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
      child: ValueListenableBuilder<bool>(
        valueListenable: media.canPublish,
        builder: (_, canPublish, __) {
          if (!canPublish) return const SizedBox.shrink();
          return Row(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              ValueListenableBuilder<bool>(
                valueListenable: media.isMicEnabled,
                builder: (_, isOn, __) => _circle(
                  theme,
                  icon: isOn ? Icons.mic : Icons.mic_off,
                  iconColor: isOn ? theme.onSurface : theme.danger,
                  onTap: media.toggleMicrophone,
                ),
              ),
              const SizedBox(width: 12),
              ValueListenableBuilder<bool>(
                valueListenable: media.isCameraEnabled,
                builder: (_, camOn, __) => Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    _circle(
                      theme,
                      icon: camOn ? Icons.videocam : Icons.videocam_off,
                      iconColor: camOn ? theme.onSurface : theme.danger,
                      onTap: media.toggleCamera,
                    ),
                    if (camOn) ...[
                      const SizedBox(width: 12),
                      _circle(theme, icon: Icons.cameraswitch_outlined, onTap: media.switchCamera),
                    ],
                    if (camOn && widget.onEffectsTap != null) ...[
                      const SizedBox(width: 12),
                      _circle(theme, icon: Icons.auto_awesome, onTap: () => widget.onEffectsTap!(context)),
                    ],
                  ],
                ),
              ),
            ],
          );
        },
      ),
    );
  }

  Widget _liveBar(UTDRoomTheme theme, UTDRoomStrings strings, bool isHostOrAdmin) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceEvenly,
        children: [
          _circle(
            theme,
            icon: Icons.chat_bubble_outline,
            onTap: () => UTDMessageInputSheet.show(context, _c.chatController),
          ),
          // Mic — only meaningful when the local user may publish.
          ValueListenableBuilder<bool>(
            valueListenable: _c.mediaController.canPublish,
            builder: (_, canPublish, __) {
              if (!canPublish) return const SizedBox.shrink();
              return ValueListenableBuilder<bool>(
                valueListenable: _c.mediaController.isMicEnabled,
                builder: (_, isOn, __) => _circle(
                  theme,
                  icon: isOn ? Icons.mic : Icons.mic_off,
                  iconColor: isOn ? theme.onSurface : theme.danger,
                  onTap: _c.mediaController.toggleMicrophone,
                ),
              );
            },
          ),
          // Camera + flip — only when the local user may publish (host/guest).
          ValueListenableBuilder<bool>(
            valueListenable: _c.mediaController.canPublish,
            builder: (_, canPublish, __) {
              if (!canPublish) return const SizedBox.shrink();
              return ValueListenableBuilder<bool>(
                valueListenable: _c.mediaController.isCameraEnabled,
                builder: (_, camOn, __) => Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    _circle(
                      theme,
                      icon: camOn ? Icons.videocam : Icons.videocam_off,
                      iconColor: camOn ? theme.onSurface : theme.danger,
                      onTap: _c.mediaController.toggleCamera,
                    ),
                    if (camOn) ...[
                      const SizedBox(width: 8),
                      _circle(
                        theme,
                        icon: Icons.cameraswitch_outlined,
                        onTap: _c.mediaController.switchCamera,
                      ),
                    ],
                    // Beauty/filters — only when the app wired a picker and the
                    // camera is live (effects apply to the local capture).
                    if (camOn && widget.onEffectsTap != null) ...[
                      const SizedBox(width: 8),
                      _circle(
                        theme,
                        icon: Icons.auto_awesome,
                        onTap: () => widget.onEffectsTap!(context),
                      ),
                    ],
                  ],
                ),
              );
            },
          ),
          ValueListenableBuilder<bool>(
            valueListenable: _c.mediaController.isSpeakerOn,
            builder: (_, isOn, __) => _circle(
              theme,
              icon: isOn ? Icons.volume_up : Icons.volume_off,
              onTap: _c.mediaController.toggleSpeaker,
            ),
          ),
          _pkButton(theme, strings),
          if (isHostOrAdmin) ...[
            _circle(
              theme,
              icon: Icons.people_alt_outlined,
              onTap: () => UTDMemberListSheet.show(context, controller: _c),
            ),
            _requestQueueButton(theme, strings),
          ] else
            _applyToSpeakButton(theme, strings),
        ],
      ),
    );
  }

  /// Ends the PK battle — for the two hosts fighting it, and nobody else.
  ///
  /// It lives here, in the row with the mic and the camera, because that is
  /// where a room control belongs and where a host looks for one. It used to
  /// be a text button floating in the middle of the lower half of the screen,
  /// over the chat.
  ///
  /// Shown only while a battle is active AND the local user is one of its two
  /// hosts: an audience member has nothing to end, and an admin who is not in
  /// the battle must not be able to end someone else's.
  Widget _pkButton(UTDRoomTheme theme, UTDRoomStrings strings) {
    final pk = _c.pkController;
    if (pk == null) return const SizedBox.shrink();
    return ValueListenableBuilder<UTDPkBattle?>(
      valueListenable: pk.battle,
      builder: (_, battle, __) {
        final local = _c.localIdentity ?? '';
        if (battle == null ||
            battle.status != UTDPkStatus.active ||
            !battle.isHost(local)) {
          return const SizedBox.shrink();
        }
        // Opens the battle panel (both hosts, the clock, End) rather than
        // ending on the spot: a single tap that kills a live battle with no
        // confirmation is not a control, it is a trap.
        return Tooltip(
          message: strings.pkInvite,
          child: _circle(
            theme,
            icon: Icons.sports_mma,
            iconColor: theme.danger,
            onTap: () =>
                UTDPkBattleSheet.show(context, controller: _c),
          ),
        );
      },
    );
  }

  /// Host/admin request-queue button with a live pending-count badge.
  Widget _requestQueueButton(UTDRoomTheme theme, UTDRoomStrings strings) {
    return ValueListenableBuilder<List<SpeakerRequest>>(
      valueListenable: _c.seatController.pendingRequests,
      builder: (_, requests, __) {
        final count = requests.length;
        return Stack(
          clipBehavior: Clip.none,
          children: [
            _circle(
              theme,
              icon: Icons.pan_tool_alt_outlined,
              onTap: () => UTDRequestQueueSheet.show(context, controller: _c),
            ),
            if (count > 0)
              Positioned(
                right: -2,
                top: -2,
                child: Container(
                  padding: const EdgeInsets.all(4),
                  constraints:
                      const BoxConstraints(minWidth: 18, minHeight: 18),
                  decoration: BoxDecoration(
                    color: theme.pendingBadge,
                    shape: BoxShape.circle,
                  ),
                  child: Text(
                    '$count',
                    textAlign: TextAlign.center,
                    style: const TextStyle(color: Colors.white, fontSize: 10),
                  ),
                ),
              ),
          ],
        );
      },
    );
  }

  /// Audience apply-to-go-live / cancel-request. The stage is always
  /// request-to-publish; the local requester's pending state is tracked locally
  /// (`_stage_request` is delivered only to host/admins).
  Widget _applyToSpeakButton(UTDRoomTheme theme, UTDRoomStrings strings) {
    return ValueListenableBuilder<List<SeatState>>(
      valueListenable: _c.seatController.seats,
      builder: (_, __, ___) {
        // Already on stage → nothing to apply for.
        if (_c.localSeatIndex >= 0) return const SizedBox.shrink();
        return ValueListenableBuilder<bool>(
          valueListenable: _c.seatController.localStageRequested,
          builder: (_, requested, __) {
            return TextButton.icon(
              style: TextButton.styleFrom(
                backgroundColor: requested ? theme.surface : theme.primary,
                foregroundColor: Colors.white,
                shape: RoundedRectangleBorder(
                  borderRadius: BorderRadius.circular(20),
                ),
              ),
              icon: Icon(
                  requested ? Icons.hourglass_top : Icons.pan_tool_alt,
                  size: 18),
              label: Text(
                  requested ? strings.cancelRequest : strings.applyToSpeak),
              onPressed: () async {
                if (requested) {
                  await _c.cancelSpeakerRequest();
                } else {
                  await _c.requestToSpeak();
                }
              },
            );
          },
        );
      },
    );
  }

  Widget _circle(
    UTDRoomTheme theme, {
    required IconData icon,
    required VoidCallback onTap,
    Color? iconColor,
  }) {
    return GestureDetector(
      onTap: onTap,
      child: Container(
        width: 44,
        height: 44,
        decoration: BoxDecoration(
          shape: BoxShape.circle,
          color: theme.iconButtonBackground,
        ),
        child: Icon(icon, color: iconColor ?? theme.onSurface, size: 22),
      ),
    );
  }
}
