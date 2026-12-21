part of '../utd_room_controller.dart';

/// Self-attribute writes and the data-send gate of [UTDRoomController].
mixin _UTDAttributes on _UTDSurface {
  /// Re-publish the local participant's cosmetic attributes mid-session (avatar,
  /// frame, frame geometry, color name changed in Profile or the Mall). Utdm
  /// fans the change to everyone currently in the room AND to anyone who joins
  /// later, so seats stay fresh without leaving and re-entering. The passed map
  /// is merged onto the existing attributes so non-cosmetic keys are preserved.
  ///
  /// Cosmetic fields are published ONLY as RTC participant *attributes*, never
  /// participant metadata (the server owns metadata: role/_device/…). See the
  /// post-connect setAttributes in [connect]'s audioSetup for the same rule.
  Future<void> updateSelfAttributes(Map<String, String> attrs) async {
    final local = _roomManager.localParticipant;
    if (local == null || attrs.isEmpty) return;
    // Any key the app re-publishes is by definition a cosmetic — keep the seat
    // controller's live-authoritative set in sync so this change wins over the
    // stale `_seats` snapshot for local + remote seats.
    seatController.registerCosmeticKeys(attrs.keys);
    // Repaint the local user's own seat IMMEDIATELY. setAttributes below only
    // sends the change to the SFU and awaits an ack — it does NOT update
    // local.attributes, and the server does not necessarily echo the update back
    // to the sender, so the local seat would otherwise keep the stale cosmetics
    // until the user rejoins. This optimistic override closes that gap; the
    // eventual echo (if any) is then a no-op.
    seatController.applyCosmeticOverride(local.identity, attrs);
    // Broadcast to everyone CURRENTLY in the room over the reliable data channel.
    // This is the authoritative path for repainting an occupied seat on peers:
    // the participant-attribute fan-out to present peers is unreliable (the same
    // reason the local echo above is unreliable), so we do not depend on it.
    // Each recipient applies it via [UTDSeatController.applyCosmeticOverride].
    // Fire-and-forget; failures are swallowed in sendData.
    // Not while banned: the media server would drop it without a word (a writing ban stops every data packet).
    if (!dataSendBlocked) {
      unawaited(
        _roomManager.sendData(<String, dynamic>{
          'type': '_cosmetic_update',
          'identity': local.identity,
          'attrs': UTDAttributeKeys.forPublish(attrs),
        }),
      );
    }
    // Also update the participant attributes so LATE joiners (who never receive
    // the one-shot data message above) get the current cosmetics on join —
    // Utdm syncs a participant's current attributes to anyone who joins later.
    final merged = <String, String>{
      ...UTDAttributeKeys.forPublish(local.attributes),
      ...UTDAttributeKeys.forPublish(attrs),
    };
    try {
      await local.setAttributes(merged);
    } catch (e) {
      _noteAttributeWriteFailure(e);
    }
  }

  /// A device writing its own attributes failed. When the project is server-owned (the default for new projects) the
  /// media server refuses every such write: say so ONCE per session, loudly (also in release builds), instead of a
  /// debug log line, so a new developer learns why the avatars are missing and what to do. Any other failure stays a
  /// non-fatal debug log.
  void _noteAttributeWriteFailure(Object e) {
    if (!sdk.utdIsServerOwnedAttributesRefusal(e)) {
      utdLog(() => '[UTDRoomController] setAttributes failed (non-fatal): $e');
      return;
    }
    if (_attrsRefusalReported) return;
    _attrsRefusalReported = true;
    utdIntegrationError(sdk.utdServerOwnedAttributesMessage, name: 'UTDAudioRoomKit');
  }

  /// True while this device may not send data at all: the room's `_chat_bans` list names the local user, or the engine
  /// took `canPublishData` away (a writing ban stops every data packet of the device, not chat alone). Chat adds
  /// nothing locally and says `chat_banned`; `_cosmetic_update` is not sent.
  @visibleForTesting
  bool get dataSendBlocked => chatBanned.value || _roomManager.dataPublishDenied;

  /// Test seam for [_noteAttributeWriteFailure].
  @visibleForTesting
  void debugNoteAttributeWriteFailure(Object e) => _noteAttributeWriteFailure(e);
}
