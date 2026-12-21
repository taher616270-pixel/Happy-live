part of '../utd_room_controller.dart';

/// Ban notices and the speaker-invitation flow of [UTDRoomController].
mixin _UTDBanInvitation on _UTDSurface {
  // ---------------------------------------------------------------------------
  // Invitation handling — full flow managed by the package
  // ---------------------------------------------------------------------------

  /// Fired exactly once when the LOCAL user is banned, from any source:
  /// - a `_banned` data message (richest: reason + expiry),
  /// - `DisconnectReason.participantRemoved` (fallback, reason unknown),
  /// - a token `403 User is banned` on (re)join.
  ///
  /// The [UTDAudioRoom] widget wires this internally to show the banned dialog
  /// and leave the room. De-duplicated via [_emitBanned].
  void Function(UTDBanNotice notice)? onBanned;

  /// The room the last [connect] targeted. Distinguishes a room SWITCH from a
  /// reconnect into the same room, which decides whether room-scoped audio
  /// state (sound-off, admin mute) is carried or cleared.
  String? _lastConnectedRoom;

  /// Clears audio state that belongs to ONE room when [joiningRoom] is a
  /// different one.
  ///
  /// The controller is reused across rooms (a room switch,
  /// restore-from-minimize), and two flags used to survive that:
  ///
  ///  * [UTDMediaController.isAllRemoteAudioMuted] — "sound off" for the room.
  ///    It is re-applied to every newly subscribed remote mic track, so
  ///    carrying it into a new room silenced every speaker there: the user
  ///    joined and heard NOBODY, on any platform, with nothing on screen to
  ///    explain it.
  ///  * [UTDMediaController.mutedByAdmin] — a moderator's mute in the room
  ///    they just left, which would keep refusing their own unmute in the new
  ///    one.
  ///
  /// Scoped to an actual room CHANGE so a reconnect into the same room keeps
  /// what the user (or a moderator) set there. A null room name counts as a
  /// change: a join we cannot identify should start audible.
  @visibleForTesting
  void debugApplyRoomScopedReset(String? joiningRoom) =>
      _applyRoomScopedReset(joiningRoom);

  void _applyRoomScopedReset(String? joiningRoom) {
    if (joiningRoom == null || joiningRoom != _lastConnectedRoom) {
      if (mediaController.isAllRemoteAudioMuted.value) {
        mediaController.muteAllRemoteAudio(false);
      }
      mediaController.setMutedByAdmin(false);
      // Speaker-off is the same room-scoped "sound off" (setSpeakerOn mutes
      // the room) — sync the icon with the unmute above, or the new room
      // would play while the volume button still shows muted.
      if (!mediaController.isSpeakerOn.value) {
        mediaController.isSpeakerOn.value = true;
      }
    }
    _lastConnectedRoom = joiningRoom;
  }

  void _emitBanned(UTDBanNotice notice) {
    // Removed by the server (ban, or signed in on another device). Coming back
    // would fight a decision made about this user, so recovery stops.
    _roomManager.stopRecovery();
    if (_banHandled) return;
    _banHandled = true;
    onBanned?.call(notice);
  }

  /// Test seam: the funnel every removal goes through.
  @visibleForTesting
  void debugEmitBanned(UTDBanNotice notice) => _emitBanned(notice);

  /// Surfaces a token `403 User is banned` as a ban notice. Called by the
  /// widget when [requestToken] throws [UTDBannedException].
  void notifyBannedFromToken() {
    _emitBanned(const UTDBanNotice.fromTokenForbidden());
  }

  /// Callback that the app sets to show an invitation UI to the user.
  /// Should return `true` if the user accepts, `false` if they decline.
  /// The package calls this when a `_speaker_invitation` event is received.
  ///
  /// The data map contains:
  /// - `invitation_id` (int)
  /// - `inviter_identity` (String)
  /// - `target_identity` (String)
  /// - `seat_index` (int?) — the specific seat the user is invited to
  ///
  /// Example usage from the app:
  /// ```dart
  /// controller.onInvitationUI = (data) async {
  ///   return await showMyInvitationDialog(data); // returns true/false
  /// };
  /// ```
  Future<bool> Function(Map<String, dynamic> data)? onInvitationUI;

  /// Fired when the user ACCEPTED a speaker invitation but could not be
  /// seated — the invitation had expired ([UTDInvitationFailure.expired]),
  /// the seat was gone ([UTDInvitationFailure.seatUnavailable]), or an
  /// unexpected error. The default widget shows a localized snack; set this
  /// to render your own feedback. Without it the failure used to be
  /// completely silent — the dialog closed and nothing happened.
  void Function(UTDInvitationFailure reason)? onInvitationFailed;

  /// Navigator key for showing default dialogs.
  /// Must be set by the app if using the default invitation dialog.
  /// Example: `controller.navigatorKey = navKey;`
  GlobalKey<NavigatorState>? navigatorKey;

  /// The room theme the kit's own dialogs (speaker invitation, ban) take their colors from. `UTDAudioRoom` sets it from its config.
  UTDRoomTheme? dialogTheme;

  late final UTDInvitationFlow _invitations = UTDInvitationFlow(
    ask: (data) {
      final custom = onInvitationUI;
      if (custom != null) return custom(data);
      final ctx = navigatorKey?.currentState?.context;
      return ctx == null ? Future.value(false) : showUTDSpeakerInvitationDialog(ctx, data, theme: dialogTheme);
    },
    accept: _host.acceptInvitationRaw,
    decline: declineInvitation,
    takeSeat: (index) => seatController.takeSeat(index, localIdentity ?? ''),
    openMic: () {
      // A late publish on a room that was left during the delay is the addTransceiver track-is-null fatal.
      Future.delayed(const Duration(milliseconds: 500), () async {
        if (_disposed || !isConnected) return;
        await mediaController.setMicrophoneEnabled(true);
        // Re-apply BT routing now that a local mic track is being published.
        await mediaController.applyBluetoothAudioRouting();
      });
    },
    onFailed: (reason) => onInvitationFailed?.call(reason),
  );

  /// Called internally when a `_speaker_invitation` event arrives (the flow is [UTDInvitationFlow]).
  Future<void> handleIncomingInvitation(Map<String, dynamic> data) => _invitations.handle(data);

  /// Decline a speaker invitation.
  Future<bool> declineInvitation(int invitationId) => _host.declineInvitation(invitationId);
}
