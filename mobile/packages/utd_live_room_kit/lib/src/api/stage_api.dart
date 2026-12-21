import 'utd_api_client.dart';

/// REST client for the live_stream **stage** endpoints.
///
/// The stage is the unbounded publisher set of a `live_stream` room: the host
/// plus any number of host-invited co-publishers. Publishing is decoupled from
/// moderation — being added to the stage grants audio/video publish only; it is
/// not a moderation role. The engine imposes NO co-publisher cap (the package
/// caps the visible tiles).
///
/// Base path: `/api/v1/rooms/:name/stage/...`
///
/// The actor is resolved server-side from the per-user bearer; `identity` is
/// sent as a dual-mode fallback. `target_identity` names the affected user.
class UTDStageApi {
  final UTDApiClient _client;

  UTDStageApi(this._client);

  /// Current stage publishers: `{ "members": [{ identity, name, role }] }`.
  ///
  /// GET /api/v1/rooms/:name/stage
  Future<Map<String, dynamic>> getStage({required String roomName}) {
    return _client.get('/api/v1/rooms/$roomName/stage');
  }

  /// Host/admin invites [targetIdentity] onto the stage (grants A/V publish).
  /// [actorIdentity] — the host/admin performing the action (dual-mode fallback).
  ///
  /// POST /api/v1/rooms/:name/stage/add
  Future<Map<String, dynamic>> addToStage({
    required String roomName,
    required String targetIdentity,
    required String actorIdentity,
  }) {
    return _client.post(
      '/api/v1/rooms/$roomName/stage/add',
      data: {'identity': actorIdentity, 'target_identity': targetIdentity},
    );
  }

  /// Host/admin removes [targetIdentity] from the stage (revokes publish).
  ///
  /// POST /api/v1/rooms/:name/stage/remove
  Future<Map<String, dynamic>> removeFromStage({
    required String roomName,
    required String targetIdentity,
    required String actorIdentity,
  }) {
    return _client.post(
      '/api/v1/rooms/$roomName/stage/remove',
      data: {'identity': actorIdentity, 'target_identity': targetIdentity},
    );
  }

  /// A co-publisher steps down from the stage on their own.
  ///
  /// POST /api/v1/rooms/:name/stage/leave
  Future<Map<String, dynamic>> leaveStage({
    required String roomName,
    required String identity,
  }) {
    return _client.post(
      '/api/v1/rooms/$roomName/stage/leave',
      data: {'identity': identity},
    );
  }

  /// Host/admin INVITES a viewer onto the stage. Unlike [addToStage] this does
  /// NOT promote: the target stays audience until they accept, and the engine
  /// delivers a targeted `_stage_invitation` to them.
  ///
  /// [expiresIn] is how long the invitation stays acceptable — the host app's
  /// choice (products differ: 60s, 120s). The engine clamps it to 10s..10min,
  /// refuses a late accept with 410, and tells both sides when it closes.
  /// Omitted = no expiry.
  ///
  /// POST /api/v1/rooms/:name/stage/invite
  Future<Map<String, dynamic>> inviteToStage({
    required String roomName,
    required String identity,
    required String targetIdentity,
    Duration? expiresIn,
  }) {
    final data = <String, dynamic>{
      'identity': identity,
      'target_identity': targetIdentity,
    };
    if (expiresIn != null) data['expires_in'] = expiresIn.inSeconds;
    return _client.post('/api/v1/rooms/$roomName/stage/invite', data: data);
  }

  /// The invitee accepts — only this promotes them and grants publish.
  ///
  /// POST /api/v1/rooms/:name/stage/invitations/:id/accept
  Future<Map<String, dynamic>> acceptStageInvitation({
    required String roomName,
    required int invitationId,
    required String identity,
  }) {
    return _client.post(
      '/api/v1/rooms/$roomName/stage/invitations/$invitationId/accept',
      data: {'identity': identity},
    );
  }

  /// The invitee refuses; they stay audience and the host is notified.
  ///
  /// POST /api/v1/rooms/:name/stage/invitations/:id/decline
  Future<Map<String, dynamic>> declineStageInvitation({
    required String roomName,
    required int invitationId,
    required String identity,
  }) {
    return _client.post(
      '/api/v1/rooms/$roomName/stage/invitations/$invitationId/decline',
      data: {'identity': identity},
    );
  }

  /// A viewer asks to go on stage. Transient signal: the engine notifies the
  /// host/admins via a `_stage_request` data message (no persisted queue). A
  /// host then calls [addToStage].
  ///
  /// POST /api/v1/rooms/:name/stage/request
  Future<Map<String, dynamic>> requestStage({
    required String roomName,
    required String identity,
  }) {
    return _client.post(
      '/api/v1/rooms/$roomName/stage/request',
      data: {'identity': identity},
    );
  }
}
