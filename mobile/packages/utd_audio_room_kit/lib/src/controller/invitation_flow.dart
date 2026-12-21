import 'dart:async';

import 'package:dio/dio.dart' show DioException;
import 'package:utd_stream_sdk/utd_stream_sdk.dart' as sdk;

import '../core/log.dart';

/// Why accepting a speaker invitation did not end with the user seated.
enum UTDInvitationFailure {
  /// The invitation no longer exists server-side: it expired, was declined on
  /// another device, or was superseded by a newer invitation.
  expired,

  /// The seat could not be secured (taken, locked, or none free). The
  /// invitation stays pending server-side, so a retry or fresh invite works.
  seatUnavailable,

  /// Anything else (network, room torn down mid-accept).
  unknown,
}

/// The incoming speaker-invitation flow: ask the app (or the default dialog), then accept or decline through the
/// room's host actions. Every outcome is explicit: the mic only opens once a seat is actually held, and a failure is
/// reported instead of silently dropped.
class UTDInvitationFlow {
  UTDInvitationFlow({
    required this.ask,
    required this.accept,
    required this.decline,
    required this.takeSeat,
    required this.openMic,
    required this.onFailed,
  });

  /// Shows the UI (the app's `onInvitationUI` or the default dialog) and answers whether the user accepts.
  final Future<bool> Function(Map<String, dynamic> data) ask;

  /// Accepts through the engine, PROPAGATING a refusal (the status tells the user what happened).
  final Future<Map<String, dynamic>?> Function(int invitationId) accept;
  final Future<bool> Function(int invitationId) decline;

  /// Takes [seatIndex] by hand: the fallback for an engine that does not seat on accept.
  final Future<bool> Function(int seatIndex) takeSeat;

  /// Opens the mic once a seat is held (the caller guards a disposed room).
  final void Function() openMic;
  final void Function(UTDInvitationFailure reason) onFailed;

  /// Called when a `_speaker_invitation` event arrives:
  /// 1. ask the app, 2. accepted → accept via the engine, 3. no seat in the answer → take the seat by hand,
  /// 4. seated → enable the mic, otherwise report why, 5. declined → decline via the engine.
  Future<void> handle(Map<String, dynamic> data) async {
    final invitationId = (data['invitation_id'] as num?)?.toInt();
    final seatIndex = (data['seat_index'] as num?)?.toInt();
    if (invitationId == null) return;

    if (!await ask(data)) {
      await decline(invitationId);
      return;
    }
    UTDInvitationFailure? failure;
    var seated = false;
    try {
      final result = await accept(invitationId);
      utdLog(() => '[UTDRoomController] handleIncomingInvitation — accept result: $result');
      seated = (result?['seat_index'] as num?) != null;
      if (!seated && seatIndex != null) seated = await takeSeat(seatIndex);
      if (!seated) failure = UTDInvitationFailure.seatUnavailable;
    } on DioException catch (e) {
      failure = mapAcceptFailure(e.response?.statusCode);
      utdLog(() => '[UTDRoomController] handleIncomingInvitation — accept ${e.response?.statusCode}: $failure');
    } on sdk.UTDStreamException catch (e) {
      failure = mapAcceptFailure(e.statusCode);
    } catch (e) {
      failure = UTDInvitationFailure.unknown;
      utdLog(() => '[UTDRoomController] handleIncomingInvitation — accept error: $e');
    }
    if (seated) {
      openMic();
    } else if (failure != null) {
      onFailed(failure);
    }
  }

  /// Why accepting a speaker invitation failed: 410 = the window the host chose ran out, 404 = it no longer exists,
  /// 409 = the seat is gone (the invitation stays pending, so a retry works).
  static UTDInvitationFailure mapAcceptFailure(int? statusCode) {
    switch (statusCode) {
      case 410:
      case 404:
        return UTDInvitationFailure.expired;
      case 409:
        return UTDInvitationFailure.seatUnavailable;
      default:
        return UTDInvitationFailure.unknown;
    }
  }
}
