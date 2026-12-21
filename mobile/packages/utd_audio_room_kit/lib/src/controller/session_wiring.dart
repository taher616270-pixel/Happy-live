import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:utd_media_client/utd_media_client.dart';

import '../api/quality_api.dart';
import '../api/utd_api_client.dart';
import '../core/attribute_keys.dart';
import '../core/log.dart';
import '../core/quality_reporter.dart';
import '../core/room_manager.dart';
import '../models/ban_model.dart';
import '../models/role_model.dart';
import 'media_controller.dart';
import 'seat_controller.dart';

/// What `UTDRoomController.connect` installs once the session is dialed: the engine's signals routed to the
/// controller's funnels. Moved out unchanged in behaviour; the controller hands it only the callbacks it needs.
class UTDSessionWiring {
  UTDSessionWiring({
    required UTDRoomManager roomManager,
    required UTDSeatController seats,
    required UTDMediaController media,
    required this.activeSpeakers,
    required bool Function() isDisposed,
    required void Function(UTDBanNotice notice) emitBanned,
    required void Function(UTDRoleChangeEvent event) handleRoleChange,
    required void Function() onForceExit,
  })  : _roomManager = roomManager,
        _seats = seats,
        _media = media,
        _isDisposed = isDisposed,
        _emitBanned = emitBanned,
        _handleRoleChange = handleRoleChange,
        _onForceExit = onForceExit;

  final UTDRoomManager _roomManager;
  final UTDSeatController _seats;
  final UTDMediaController _media;
  final ValueNotifier<Set<String>> activeSpeakers;
  final bool Function() _isDisposed;
  final void Function(UTDBanNotice notice) _emitBanned;
  final void Function(UTDRoleChangeEvent event) _handleRoleChange;
  final void Function() _onForceExit;

  StreamSubscription<List<Participant>>? _activeSpeakersSub;

  /// ActiveSpeakersChangedEvent only fires on speaker-set changes, so a silent new room would never correct a stale
  /// set — callers reset it on (re)connect and leave.
  void resetActiveSpeakers() {
    if (activeSpeakers.value.isNotEmpty) activeSpeakers.value = const {};
  }

  void cancelActiveSpeakers() {
    _activeSpeakersSub?.cancel();
    _activeSpeakersSub = null;
  }

  /// Active speakers are event-driven: the server's speaker update lands in the same event-loop turn instead of
  /// waiting on a poll tick. Subscribed before any post-connect await so no event is dropped.
  void listenActiveSpeakers() {
    _activeSpeakersSub = _roomManager.activeSpeakersStream.listen((speakers) {
      if (_isDisposed()) return;
      final speaking = <String>{for (final p in speakers) p.identity.toString()};
      if (!setEquals(activeSpeakers.value, speaking)) {
        activeSpeakers.value = speaking;
      }
    });
  }

  /// Routes ban / kick / role / force-mute / force-exit signals to the controller.
  void bindSignals() {
    // Ban signals (data message + server removal) go to the single funnel.
    _seats.onBanned = (data) => _emitBanned(UTDBanNotice.fromData(data));
    _roomManager.onParticipantRemoved = () => _emitBanned(const UTDBanNotice.fromDisconnect());

    // Single-active-session takeover: a `_kicked` (`signed_in_elsewhere`) data message rides the SAME exit funnel
    // (de-duped by the controller), so the participantRemoved that follows it won't double-fire as a ban. Arriving
    // first it shows the correct "signed in on another device" message instead of a generic removal.
    // `_removed`: the host removed this user (a kick). Same funnel, so the removal that follows does not fire a second notice.
    // With `reason: service_suspended` the whole project was stopped: the notice says so ([UTDBanNotice.isServiceSuspended]).
    _seats.onRemoved = (data) => _emitBanned(UTDBanNotice.fromRemovedMessage(data));
    _seats.onKicked = (data) => _emitBanned(UTDBanNotice.fromKicked(data['reason'] as String?));

    // `_role_change` data messages go into the role cache + stream.
    _seats.onRoleChanged = (data) => _handleRoleChange(UTDRoleChangeEvent.fromData(data));

    // Admin/host force-mute of the local user. `true` sets the admin-mute flag (user can't self-unmute) and
    // defensively mutes the local track. `false` clears the flag via applyAdminUnmute — the REST unmute re-enabled
    // the track server-side, so the mic returns to live on its own (we must NOT re-mute it, that would fight the
    // server). A self-mute never routes through here.
    _seats.onForceMuteEvent = (muted) {
      if (muted) {
        _media.setMutedByAdmin(true);
        _media.setMicrophoneEnabled(false);
      } else {
        _media.applyAdminUnmute();
      }
    };

    // The reconnection handler's force-exit (>60s disconnect), surfaced to the app by the controller.
    _seats.onForceExit = _onForceExit;
  }
}

/// Post-connect audio/identity setup. None of it is required for receiving audio, so the controller runs it
/// UNAWAITED for every join; the BT → mic-publish → BT → attributes ordering lives in the sequential awaits here.
/// A `leave()` during setup is handled by the media controller's op-epoch / cancelPendingPublish machinery.
Future<void> utdJoinAudioSetup({
  required UTDMediaController media,
  required UTDSeatController seats,
  required UTDRoomManager roomManager,
  required bool useSpeaker,
  required bool enableMicOnJoin,
  required Map<String, String> userAttributes,
  required void Function(Object error) onAttributeWriteFailure,
}) async {
  try {
    // When the room wants loud output, prefer a connected Bluetooth headset over the phone speaker (privacy). It
    // re-applies the Android audio config AFTER the RTC engine's connect set MODE_IN_COMMUNICATION (which
    // otherwise disables routing) — this is what makes BT actually work.
    if (useSpeaker) {
      await media.applyBluetoothAudioRouting();
    } else {
      await media.setSpeakerOn(false);
    }
    if (enableMicOnJoin) {
      await media.setMicrophoneEnabled(true);
      // Publishing the local mic track is when MODE_IN_COMMUNICATION matters most — re-apply BT routing so the
      // captured audio also routes to the headset.
      if (useSpeaker) {
        await media.applyBluetoothAudioRouting();
      }
    }

    // Cosmetic fields (avatar, frame, color name) are published ONLY as RTC participant *attributes* — never
    // participant metadata. The server owns metadata (role/_device/...); a client self-writing metadata would let a
    // peer spoof its role in broadcast metadata (M2).
    if (userAttributes.isNotEmpty) {
      // These keys ARE the app's cosmetic set. Register them so a mid-session change repaints occupied seats and
      // reaches late joiners.
      seats.registerCosmeticKeys(userAttributes.keys);
      try {
        await roomManager.localParticipant?.setAttributes(UTDAttributeKeys.forPublish(userAttributes));
      } catch (e) {
        onAttributeWriteFailure(e);
      }
    }
  } catch (e) {
    utdLog(() => '[UTDRoomController] post-connect audio setup failed (non-fatal): $e');
  }
}

/// Quality telemetry: the engine sees signaling, not media — packet loss / jitter / RTT only exist client-side,
/// so the kit samples getStats() and reports them (see [UTDQualityReporter]). Restarted per (re)connect so the
/// counters baseline against the new RTC session.
class UTDQualityTelemetry {
  UTDQualityTelemetry({
    required UTDRoomManager roomManager,
    required UTDApiClient? Function() apiClient,
    required bool Function() isConnected,
  })  : _roomManager = roomManager,
        _apiClient = apiClient,
        _isConnected = isConnected;

  final UTDRoomManager _roomManager;
  final UTDApiClient? Function() _apiClient;
  final bool Function() _isConnected;

  UTDQualityApi? api;
  bool _warnedNoToken = false;
  UTDQualityReporter? _reporter;

  void restart(String? roomName) {
    _reporter?.stop();
    final room = roomName ?? _roomManager.room?.name;
    final identity = _roomManager.localParticipant?.identity;
    // Don't poll an endpoint that will reject every request. The privileged routes need the per-user bearer, and
    // the bearer only lands when a token response is adopted (every answer of the app's tokenProvider is). A session
    // that skipped that used to report silently into a 401 forever: measured at 995 rejected reports in one day, ~29% of all quality traffic.
    // Failing loudly once beats failing quietly every ten seconds.
    final qualityApi = api;
    if (qualityApi != null && _apiClient()?.hasUserToken != true) {
      if (!_warnedNoToken) {
        _warnedNoToken = true;
        utdLog(() => '⚠️ [UTDRoomController] quality telemetry is OFF: no user token '
            'on the API client. If your app mints tokens on its own backend, call '
            'controller.adoptTokenResponse(res) after initApi() and before connect().');
      }
    } else if (qualityApi != null && room != null && identity != null) {
      _reporter = UTDQualityReporter(
        api: qualityApi,
        roomName: room,
        identity: identity,
        localParticipant: () => _roomManager.localParticipant,
        remoteParticipants: () => _roomManager.remoteParticipants,
        isConnected: _isConnected,
        // Latency for EVERY report, listeners included — sender stats only exist while publishing.
        transportRttMs: _roomManager.transportRttMs,
      )..start();
    }
  }

  void stop() {
    _reporter?.stop();
    _reporter = null;
  }
}
