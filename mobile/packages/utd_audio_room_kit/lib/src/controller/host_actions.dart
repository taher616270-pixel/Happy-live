import 'package:utd_stream_sdk/utd_stream_sdk.dart' as sdk;

import '../api/utd_api_client.dart';
import '../core/log.dart';
import '../core/room_ops_bridge.dart';
import '../models/ban_model.dart';
import '../models/role_model.dart';
import 'seat_controller.dart';

/// The in-room actions a participant or host performs over the engine's HTTP API: the speaker flow, bans, roles
/// and the chat lock. The wire lives in the SDK's [sdk.UTDRoomOps]; this class adds the kit's rules on top (needs
/// `initApi`, a room and a local identity; a refusal is logged and answered with a neutral value). Moved out of
/// `UTDRoomController` unchanged in behaviour; the controller keeps the documented public methods and delegates.
class UTDHostActions {
  UTDHostActions({
    required UTDApiClient? Function() apiClient,
    required String? Function() roomId,
    required String? Function() localIdentity,
    required UTDSeatController Function() seats,
    required void Function(String identity, String role) applyRoleOverlay,
    required Duration? Function() invitationTimeout,
  })  : _apiClient = apiClient,
        _roomId = roomId,
        _localIdentity = localIdentity,
        _seats = seats,
        _applyRoleOverlay = applyRoleOverlay,
        _invitationTimeout = invitationTimeout {
    ops = sdk.UTDRoomOps(
      UTDKitRoomHttp(apiClient),
      roomName: roomId,
      actor: localIdentity,
      onIntegrationError: utdIntegrationError,
    );
  }

  final UTDApiClient? Function() _apiClient;
  final String? Function() _roomId;
  final String? Function() _localIdentity;
  final UTDSeatController Function() _seats;
  final void Function(String identity, String role) _applyRoleOverlay;
  final Duration? Function() _invitationTimeout;

  late final sdk.UTDRoomOps ops;

  /// Runs a host action that answers `orElse` instead of throwing: needs `initApi`, a room and a local identity; a
  /// refusal is logged and answered as [orElse].
  Future<T> _act<T>(String what, T orElse, Future<T> Function() run) async {
    if (_apiClient() == null || _roomId() == null || _localIdentity() == null) return orElse;
    try {
      return await run();
    } catch (e) {
      utdLog(() => '[UTDRoomController] $what error: $e');
      return orElse;
    }
  }

  /// Applies the synced seat `state` an approve/accept answers, so the actor sees the seat without waiting for the
  /// `_seat_update` broadcast (generation/room-guarded; no-op otherwise).
  Future<Map<String, dynamic>?> _actApplyingState(String what, Future<Map<String, dynamic>> Function() run) {
    final seats = _seats();
    final gen = seats.applyGeneration;
    final room = _roomId();
    return _act<Map<String, dynamic>?>(what, null, () async {
      final res = await run();
      seats.applyMutationResponse(res, gen: gen, roomId: room);
      return res;
    });
  }

  Future<Map<String, dynamic>?> requestToSpeak() => _act('requestToSpeak', null, ops.requestToSpeak);

  Future<bool> cancelSpeakerRequest() => _act('cancelSpeakerRequest', false, () async {
        await ops.cancelSpeakerRequest();
        return true;
      });

  Future<Map<String, dynamic>?> approveSpeakerRequest(int requestId) =>
      _actApplyingState('approveSpeakerRequest', () => ops.approveRequest(requestId));

  Future<bool> rejectSpeakerRequest(int requestId) => _act('rejectSpeakerRequest', false, () async {
        await ops.rejectRequest(requestId);
        return true;
      });

  Future<Map<String, dynamic>?> inviteToSpeak(String targetIdentity, {int? seatIndex, Duration? expiresIn}) =>
      _act('inviteToSpeak', null,
          () => ops.inviteToSpeak(targetIdentity, seatIndex: seatIndex, expiresIn: expiresIn ?? _invitationTimeout()));

  Future<Map<String, dynamic>?> acceptInvitation(int invitationId) =>
      _actApplyingState('acceptInvitation', () => ops.acceptInvitation(invitationId));

  /// Raw accept that PROPAGATES HTTP failures (the public accept flattens them to null).
  Future<Map<String, dynamic>?> acceptInvitationRaw(int invitationId) async {
    if (_apiClient() == null || _roomId() == null || _localIdentity() == null) return null;
    final seats = _seats();
    final gen = seats.applyGeneration;
    final room = _roomId();
    final res = await ops.acceptInvitation(invitationId);
    seats.applyMutationResponse(res, gen: gen, roomId: room);
    return res;
  }

  Future<bool> declineInvitation(int invitationId) => _act('declineInvitation', false, () async {
        await ops.declineInvitation(invitationId);
        return true;
      });

  Future<bool> banUser(String identity, {String? reason, int? durationSeconds, bool global = false}) async {
    final roomName = global ? null : _roomId();
    if (_apiClient() == null || (!global && roomName == null)) return false;
    try {
      await ops.ban(identity, roomName: roomName, reason: reason, durationSeconds: durationSeconds);
      return true;
    } catch (e) {
      utdLog(() => '[UTDRoomController] banUser error: $e');
      return false;
    }
  }

  Future<bool> unbanUser(String identity, {bool global = false, String? roomName}) async {
    if (_apiClient() == null) return false;
    try {
      await ops.unban(identity, roomName: global ? null : (roomName ?? _roomId()));
      return true;
    } catch (e) {
      utdLog(() => '[UTDRoomController] unbanUser error: $e');
      return false;
    }
  }

  Future<UTDBanListPage?> listBans({int page = 1, int perPage = 20}) async {
    if (_apiClient() == null) return null;
    try {
      return UTDBanListPage.fromJson(await ops.listBans(page: page, perPage: perPage));
    } catch (e) {
      utdLog(() => '[UTDRoomController] listBans error: $e');
      return null;
    }
  }

  /// Throws on a REST error so the caller can map `403/404/409/422` to a user-facing message.
  Future<UTDRoleChangeResult> changeRole({required String targetIdentity, required String role}) async {
    if (_apiClient() == null) throw StateError('initApi() must be called before changeRole()');
    if (_roomId() == null || _localIdentity() == null) throw StateError('Room/actor not ready for changeRole()');
    final result = UTDRoleChangeResult.fromJson(await ops.changeRole(targetIdentity, role));
    // Optimistic — the broadcast `_role_change` confirms shortly after.
    if (result.identity.isNotEmpty) _applyRoleOverlay(result.identity, result.role);
    return result;
  }

  Future<UTDRoleListPage?> listByRole(String role, {int page = 1, int perPage = 20}) async {
    if (_apiClient() == null || _roomId() == null) return null;
    try {
      return UTDRoleListPage.fromJson(await ops.listByRole(role, page: page, perPage: perPage));
    } catch (e) {
      utdLog(() => '[UTDRoomController] listByRole error: $e');
      return null;
    }
  }

  Future<bool> setCommentsLocked(bool locked) => _act('setCommentsLocked', false, () => ops.setCommentsLocked(locked));
}
