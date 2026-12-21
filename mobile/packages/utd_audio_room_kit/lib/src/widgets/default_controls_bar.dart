import 'dart:async';

import 'package:flutter/material.dart';
import 'package:utd_media_client/utd_media_client.dart' show UtdmMusicState, UtdmMusicStatus;

import '../controller/media_controller.dart' show UTDVoiceMode;
import '../controller/utd_room_controller.dart';
import '../models/participant_model.dart';
import '../models/role_model.dart';
import '../models/room_action.dart';
import '../models/seat_model.dart';
import '../theme/utd_room_scope.dart';
import '../theme/utd_room_strings.dart';
import '../theme/utd_room_theme.dart';
import 'message_input_sheet.dart';
import '../controller/music_controller.dart';
import 'sheets/music_sheet.dart';
import 'sheets/ban_management_sheet.dart';
import 'sheets/member_list_sheet.dart';
import 'sheets/request_queue_sheet.dart';
import 'sheets/utd_sheet.dart';

/// The built-in role-aware controls bar of the default room page (4.1.0; mounted when the app gives no `controlsBarWidget`).
///
/// From the start of the line: a chat capsule ("Type a message…", or a lock when the host locked comments), then the microphone (when the
/// user may publish), the speaker, the speak-request queue (host and admin, with a count), the app's own [extraActions] and "More". A user
/// who is not on a seat sees **"Take the mic"** in place of the microphone (a free seat is taken for them); in `request` seat mode that
/// place holds "Apply to speak" instead. "More" opens a grid: members, music mode, lock comments, banned members, minimize, the app's
/// actions placed there. Every button has a word under it ([showLabels]), a tooltip, a screen-reader label and a 48 dp touch area.
class UTDDefaultControlsBar extends StatefulWidget {
  final UTDRoomController controller;

  /// Whether "Minimize the room" is offered in the More sheet.
  final bool enableMinimize;

  /// Whether a word is drawn under each round button (the bar is 74 dp high with them, 60 without).
  final bool showLabels;

  /// The app's own buttons (`UTDAudioRoomConfig.extraActions`).
  final List<UTDRoomAction> extraActions;

  const UTDDefaultControlsBar({
    super.key,
    required this.controller,
    this.enableMinimize = true,
    this.showLabels = true,
    this.extraActions = const [],
  });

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
    // Role has no ValueNotifier; rebuild when the local user's role changes or when participant metadata (which carries role) updates.
    _roleSub = _c.roleChangeStream.listen((e) {
      if (!mounted) return;
      if (e.identity == _c.localIdentity) setState(() {});
    });
    _participantsSub = _c.participantsStream.listen((_) {
      if (mounted) setState(() {});
    });
    _c.mediaController.mutedByAdmin.addListener(_onMutedByHost);
  }

  @override
  void dispose() {
    _roleSub?.cancel();
    _participantsSub?.cancel();
    _c.mediaController.mutedByAdmin.removeListener(_onMutedByHost);
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final scope = UTDRoomScope.maybeOf(context);
    final theme = scope?.theme ?? const UTDRoomTheme();
    final strings = scope?.strings ?? UTDRoomStrings.en();
    final isHostOrAdmin = _c.isHostOrAdmin;
    final barActions = widget.extraActions.where((a) => a.placement == UTDRoomActionPlacement.bar).toList();

    return Padding(
      padding: const EdgeInsetsDirectional.only(start: 12, end: 12, top: 8, bottom: 6),
      child: SizedBox(
        height: widget.showLabels ? 60 : 46,
        child: Row(
          children: [
            Expanded(child: _chatCapsule(theme, strings)),
            const SizedBox(width: 8),
            _micSlot(theme, strings),
            ValueListenableBuilder<bool>(
              valueListenable: _c.mediaController.isSpeakerOn,
              builder: (_, on, __) => _gap(
                _RoundControl(
                  key: const ValueKey('bar-speaker'),
                  theme: theme,
                  icon: on ? Icons.volume_up_rounded : Icons.volume_off_rounded,
                  iconColor: on ? null : theme.dangerOnSurface,
                  label: strings.speakerLabel,
                  showLabel: widget.showLabels,
                  onTap: _c.mediaController.toggleSpeaker,
                ),
              ),
            ),
            if (isHostOrAdmin) _musicButton(theme, strings),
            if (isHostOrAdmin) _requestsButton(theme, strings),
            for (final a in barActions)
              _gap(
                _RoundControl(
                  key: ValueKey('bar-action-${a.label}'),
                  theme: theme,
                  icon: a.icon,
                  label: a.label,
                  showLabel: widget.showLabels,
                  badgeCount: a.badgeCount,
                  onTap: a.onTap,
                ),
              ),
            _gap(
              _RoundControl(
                key: const ValueKey('bar-more'),
                theme: theme,
                icon: Icons.more_horiz_rounded,
                label: strings.moreLabel,
                showLabel: widget.showLabels,
                onTap: () => _showMore(context),
              ),
            ),
          ],
        ),
      ),
    );
  }

  /// The music button of the bar: only while a song is loaded (playing or paused), for a host or admin, so the player is one tap away
  /// to stop it. Filled with the primary color while it plays.
  Widget _musicButton(UTDRoomTheme theme, UTDRoomStrings strings) {
    final scope = UTDRoomScope.of(context);
    final picker = scope.musicFilePicker;
    if (picker == null || !UTDMusicController.isAvailable) return const SizedBox.shrink();
    return ValueListenableBuilder<UtdmMusicStatus>(
      valueListenable: _c.music.status,
      builder: (_, st, __) {
        if (!st.hasMedia || st.state == UtdmMusicState.idle) return const SizedBox.shrink();
        final playing = st.state == UtdmMusicState.playing;
        return _gap(
          _RoundControl(
            key: const ValueKey('bar-music'),
            theme: theme,
            icon: Icons.music_note_rounded,
            iconColor: playing ? theme.onPrimary : theme.onSurface,
            fill: playing ? theme.primary : theme.iconButtonBackground,
            label: strings.musicTitle,
            showLabel: widget.showLabels,
            onTap: () => UTDMusicSheet.show(context, music: _c.music, pickFile: picker),
          ),
        );
      },
    );
  }

  Widget _gap(Widget child) => Padding(padding: const EdgeInsetsDirectional.only(start: 8), child: child);

  /// The chat capsule, or a round chat button when the line is too narrow for a capsule.
  Widget _chatCapsule(UTDRoomTheme theme, UTDRoomStrings strings) {
    return ListenableBuilder(
      listenable: Listenable.merge([_c.commentsLocked, _c.chatMuted]),
      builder: (_, __) {
        final locked = !_c.canIComment;
        // A member muted by the host is told so; a locked room (or a ban) keeps its own text.
        final lockedText = _c.chatMuted.value ? strings.chatMutedNotice : strings.commentsLocked;
        final icon = locked ? Icons.lock_outline_rounded : Icons.chat_bubble_outline_rounded;
        final hint = locked ? lockedText : strings.messageHint;
        void tap() {
          if (locked) {
            ScaffoldMessenger.maybeOf(context)?.showSnackBar(SnackBar(content: Text(lockedText)));
          } else {
            UTDMessageInputSheet.show(context, _c.chatController);
          }
        }

        return LayoutBuilder(
          builder: (context, box) {
            if (box.maxWidth < 96) {
              return Align(
                alignment: AlignmentDirectional.centerStart,
                child: _RoundControl(
                  key: const ValueKey('bar-chat'),
                  theme: theme,
                  icon: icon,
                  iconColor: locked ? theme.dangerOnSurface : null,
                  label: locked ? hint : strings.chatLabel,
                  showLabel: widget.showLabels,
                  onTap: tap,
                ),
              );
            }
            return Semantics(
              button: true,
              label: hint,
              child: Tooltip(
                message: hint,
                child: InkResponse(
                  key: const ValueKey('bar-chat'),
                  onTap: tap,
                  radius: 30,
                  containedInkWell: true,
                  highlightShape: BoxShape.rectangle,
                  borderRadius: BorderRadius.circular(22),
                  child: Align(
                    alignment: widget.showLabels ? Alignment.topCenter : Alignment.center,
                    child: Container(
                      height: 44,
                      padding: const EdgeInsets.symmetric(horizontal: 14),
                      decoration: BoxDecoration(color: theme.iconButtonBackground, borderRadius: BorderRadius.circular(22)),
                      child: Row(
                        children: [
                          Icon(icon, size: 18, color: locked ? theme.dangerOnSurface : theme.onSurfaceMuted),
                          const SizedBox(width: 8),
                          Expanded(
                            child: Text(hint, maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(color: theme.onSurfaceMuted, fontSize: 14)),
                          ),
                        ],
                      ),
                    ),
                  ),
                ),
              ),
            );
          },
        );
      },
    );
  }

  /// The place of the microphone: the mic button for a user who may publish; "Take the mic" for one who is not on a seat; "Apply to speak"
  /// in `request` seat mode.
  Widget _micSlot(UTDRoomTheme theme, UTDRoomStrings strings) {
    return ValueListenableBuilder<List<SeatState>>(
      valueListenable: _c.seatController.seats,
      builder: (_, __, ___) => ValueListenableBuilder<bool>(
        valueListenable: _c.mediaController.mutedByAdmin,
        builder: (_, adminMuted, __) => ValueListenableBuilder<bool>(
        valueListenable: _c.mediaController.canPublish,
        builder: (_, canPublish, __) {
          final onSeat = _c.localSeatIndex >= 0;
          // The host muted this user: the button stays where it was, told by icon, fill and word, and a tap says why (it never opens the mic).
          if (onSeat && adminMuted) {
            return _RoundControl(
              key: const ValueKey('bar-muted-by-host'),
              theme: theme,
              icon: Icons.mic_off_rounded,
              fill: theme.danger,
              iconColor: theme.onDanger,
              label: strings.mutedByHostLabel,
              showLabel: widget.showLabels,
              onTap: () => _note(strings.mutedByHostMessage),
            );
          }
          if (onSeat && canPublish) {
            return ValueListenableBuilder<bool>(
              valueListenable: _c.mediaController.isMicEnabled,
              builder: (_, on, __) => _RoundControl(
                key: const ValueKey('bar-mic'),
                theme: theme,
                icon: on ? Icons.mic_rounded : Icons.mic_off_rounded,
                // The state is told by the icon, the fill and the word, never by a color alone.
                fill: on ? null : theme.danger,
                iconColor: on ? null : theme.onDanger,
                label: on ? strings.micLabel : strings.mutedLabel,
                showLabel: widget.showLabels,
                onTap: _c.mediaController.toggleMicrophone,
              ),
            );
          }
          if (onSeat) return const SizedBox.shrink();
          return ValueListenableBuilder<String>(
            valueListenable: _c.seatController.seatMode,
            builder: (_, mode, __) => mode == 'request' ? _applyToSpeak(theme, strings) : _takeMic(theme, strings),
          );
        },
        ),
      ),
    );
  }

  bool _wasMutedByHost = false;

  /// One floating message, above the bar (the bottom margin keeps it off the buttons).
  void _note(String text) {
    final messenger = ScaffoldMessenger.maybeOf(context);
    messenger
      ?..clearSnackBars()
      ..showSnackBar(SnackBar(content: Text(text), behavior: SnackBarBehavior.floating, margin: const EdgeInsets.fromLTRB(16, 0, 16, 90), shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12))));
  }

  /// The host muted the user, or let them speak again: said once, at that moment.
  void _onMutedByHost() {
    if (!mounted) return;
    final muted = _c.mediaController.mutedByAdmin.value;
    if (muted == _wasMutedByHost) return;
    _wasMutedByHost = muted;
    final strings = UTDRoomScope.maybeOf(context)?.strings;
    if (strings == null) return;
    _note(muted ? strings.mutedByHostMessage : strings.canSpeakNowMessage);
  }

  /// "Take the mic": puts the user on the first free seat.
  Widget _takeMic(UTDRoomTheme theme, UTDRoomStrings strings) {
    final me = _c.localIdentity;
    if (me == null || _c.seatController.firstFreeSeatFor(me) < 0) return const SizedBox.shrink();
    return _pill(
      key: const ValueKey('bar-take-mic'),
      theme: theme,
      icon: Icons.mic_rounded,
      text: strings.takeMic,
      onTap: () => _c.seatController.takeFirstFreeSeat(me),
    );
  }

  Widget _applyToSpeak(UTDRoomTheme theme, UTDRoomStrings strings) {
    return ValueListenableBuilder<List<SpeakerRequest>>(
      valueListenable: _c.seatController.pendingRequests,
      builder: (_, requests, __) {
        final me = _c.localIdentity;
        final requested = me != null && requests.any((r) => r.identity == me);
        return _pill(
          key: const ValueKey('bar-apply'),
          theme: theme,
          icon: requested ? Icons.hourglass_top_rounded : Icons.pan_tool_alt_rounded,
          text: requested ? strings.cancelRequest : strings.applyToSpeak,
          onTap: () async {
            if (requested) {
              await _c.cancelSpeakerRequest();
            } else {
              await _c.requestToSpeak();
            }
          },
        );
      },
    );
  }

  /// A capsule in the primary color (44 dp high).
  Widget _pill({required Key key, required UTDRoomTheme theme, required IconData icon, required String text, required VoidCallback onTap}) {
    return Align(
      alignment: widget.showLabels ? Alignment.topCenter : Alignment.center,
      child: Semantics(
        button: true,
        label: text,
        child: Tooltip(
          message: text,
          child: InkResponse(
            key: key,
            onTap: onTap,
            radius: 30,
            containedInkWell: true,
            highlightShape: BoxShape.rectangle,
            borderRadius: BorderRadius.circular(22),
            child: Container(
              height: 44,
              padding: const EdgeInsets.symmetric(horizontal: 14),
              decoration: BoxDecoration(color: theme.primary, borderRadius: BorderRadius.circular(22)),
              child: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Icon(icon, size: 18, color: theme.onPrimary),
                  const SizedBox(width: 8),
                  Text(text, style: TextStyle(color: theme.onPrimary, fontSize: 13, fontWeight: FontWeight.w600)),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }

  /// Host/admin request-queue button with a live pending-count badge.
  Widget _requestsButton(UTDRoomTheme theme, UTDRoomStrings strings) {
    return ValueListenableBuilder<String>(
      valueListenable: _c.seatController.seatMode,
      builder: (_, mode, __) {
        if (mode != 'request') return const SizedBox.shrink();
        return ValueListenableBuilder<List<SpeakerRequest>>(
          valueListenable: _c.seatController.pendingRequests,
          builder: (_, requests, __) => _gap(
            _RoundControl(
              key: const ValueKey('bar-requests'),
              theme: theme,
              icon: Icons.pan_tool_alt_rounded,
              label: strings.requestsLabel,
              showLabel: widget.showLabels,
              badgeCount: requests.length,
              onTap: () => UTDRequestQueueSheet.show(context, controller: _c),
            ),
          ),
        );
      },
    );
  }

  /// The "More" sheet: a grid of round buttons, a word under each.
  void _showMore(BuildContext context) {
    final isHostOrAdmin = _c.isHostOrAdmin;
    final moreActions = widget.extraActions.where((a) => a.placement == UTDRoomActionPlacement.more).toList();
    showUTDRoomSheet<void>(
      context,
      // A Builder: the scope is re-established above the sheet body, so it is read from a context inside it.
      builder: (outer) => Builder(builder: (sheetContext) {
        final scope = UTDRoomScope.of(sheetContext);
        final t = scope.theme;
        final s = scope.strings;

        Widget cell(Key key, IconData icon, String label, VoidCallback onTap, {Color? ink, int badge = 0}) => _MoreCell(
              key: key,
              theme: t,
              icon: icon,
              label: label,
              iconColor: ink,
              onTap: () {
                Navigator.of(sheetContext).pop();
                onTap();
              },
            );

        final cells = <Widget>[
          cell(const ValueKey('more-members'), Icons.people_alt_rounded, s.memberList, () => UTDMemberListSheet.show(context, controller: _c)),
          if (isHostOrAdmin && scope.musicFilePicker != null && UTDMusicController.isAvailable)
            cell(
              const ValueKey('more-music-player'),
              Icons.queue_music_rounded,
              s.musicTitle,
              () => UTDMusicSheet.show(context, music: _c.music, pickFile: scope.musicFilePicker!),
            ),
          if (scope.showMusicModeButton && _c.mediaController.canPublish.value && _c.localSeatIndex >= 0)
            ValueListenableBuilder<UTDVoiceMode>(
              valueListenable: _c.mediaController.voiceMode,
              builder: (_, mode, __) {
                final music = mode == UTDVoiceMode.music;
                return cell(
                  const ValueKey('more-music'),
                  music ? Icons.music_note_rounded : Icons.music_off_rounded,
                  music ? s.musicModeOffLabel : s.musicModeLabel,
                  () => _c.mediaController.setVoiceMode(music ? UTDVoiceMode.speech : UTDVoiceMode.music),
                );
              },
            ),
          if (isHostOrAdmin)
            ValueListenableBuilder<bool>(
              valueListenable: _c.commentsLocked,
              builder: (_, locked, __) => cell(
                const ValueKey('more-lock-comments'),
                locked ? Icons.lock_open_rounded : Icons.lock_rounded,
                locked ? s.unlockComments : s.lockComments,
                () => _c.setCommentsLocked(!locked),
              ),
            ),
          if (isHostOrAdmin)
            cell(const ValueKey('more-banned'), Icons.block_rounded, s.bannedMembersLabel, () => UTDBanManagementSheet.show(context, controller: _c)),
          if (widget.enableMinimize)
            cell(const ValueKey('more-minimize'), Icons.picture_in_picture_alt_rounded, s.minimizeRoom, () => _c.minimize.startMinimize(context)),
          for (final a in moreActions) cell(ValueKey('more-action-${a.label}'), a.icon, a.label, a.onTap),
        ];

        return Padding(
          padding: const EdgeInsets.all(16),
          child: Wrap(
            spacing: 0,
            runSpacing: 16,
            children: [for (final c in cells) SizedBox(width: (MediaQuery.sizeOf(sheetContext).width - 32) / 4, child: c)],
          ),
        );
      }),
    );
  }
}

/// A round control: a 44 dp circle in a 52 dp column, the word under it, a tooltip, a screen-reader label, and a 48 dp touch area.
class _RoundControl extends StatelessWidget {
  final UTDRoomTheme theme;
  final IconData icon;
  final String label;
  final bool showLabel;
  final VoidCallback onTap;
  final Color? fill;
  final Color? iconColor;
  final int badgeCount;

  const _RoundControl({
    super.key,
    required this.theme,
    required this.icon,
    required this.label,
    required this.onTap,
    this.showLabel = true,
    this.fill,
    this.iconColor,
    this.badgeCount = 0,
  });

  @override
  Widget build(BuildContext context) {
    final circle = Container(
      width: 44,
      height: 44,
      decoration: BoxDecoration(shape: BoxShape.circle, color: fill ?? theme.iconButtonBackground),
      child: Icon(icon, color: iconColor ?? theme.onSurface, size: 22),
    );
    return Semantics(
      button: true,
      label: label,
      child: Tooltip(
        message: label,
        child: InkResponse(
          onTap: onTap,
          radius: 28,
          child: ConstrainedBox(
            constraints: const BoxConstraints(minWidth: 52, minHeight: 48),
            child: Column(
              mainAxisAlignment: MainAxisAlignment.center,
              mainAxisSize: MainAxisSize.min,
              children: [
                Stack(
                  clipBehavior: Clip.none,
                  children: [
                    circle,
                    if (badgeCount > 0)
                      PositionedDirectional(
                        top: -4,
                        end: -4,
                        child: Container(
                          constraints: const BoxConstraints(minWidth: 18, minHeight: 18),
                          padding: const EdgeInsets.symmetric(horizontal: 4),
                          decoration: BoxDecoration(color: theme.pendingBadge, shape: BoxShape.circle),
                          alignment: Alignment.center,
                          child: Text('$badgeCount', style: TextStyle(color: theme.onDanger, fontSize: 11, fontWeight: FontWeight.w700)),
                        ),
                      ),
                  ],
                ),
                if (showLabel)
                  Padding(
                    padding: const EdgeInsets.only(top: 2),
                    child: SizedBox(
                      width: 52,
                      child: FittedBox(
                        fit: BoxFit.scaleDown,
                        child: Text(label, maxLines: 1, style: TextStyle(color: theme.onSurfaceMuted, fontSize: 11, height: 1.1, fontWeight: FontWeight.w500)),
                      ),
                    ),
                  ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// A cell of the More grid: a 52 dp circle with a 24 dp icon, up to two lines of label under it.
class _MoreCell extends StatelessWidget {
  final UTDRoomTheme theme;
  final IconData icon;
  final String label;
  final VoidCallback onTap;
  final Color? iconColor;

  const _MoreCell({super.key, required this.theme, required this.icon, required this.label, required this.onTap, this.iconColor});

  @override
  Widget build(BuildContext context) {
    return Semantics(
      button: true,
      label: label,
      child: InkResponse(
        onTap: onTap,
        radius: 36,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Container(
              width: 52,
              height: 52,
              decoration: BoxDecoration(shape: BoxShape.circle, color: theme.iconButtonBackground),
              child: Icon(icon, color: iconColor ?? theme.onSurface, size: 24),
            ),
            const SizedBox(height: 6),
            Text(label, maxLines: 2, textAlign: TextAlign.center, overflow: TextOverflow.ellipsis, style: TextStyle(color: theme.onSurface, fontSize: 12)),
          ],
        ),
      ),
    );
  }
}
