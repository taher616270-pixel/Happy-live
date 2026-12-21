import 'utd_api_client.dart';

/// REST client for the **PK battles** endpoints (`/api/v1/pk`).
///
/// A PK battle is a timed head-to-head between two live rooms' hosts. The engine
/// owns the whole lifecycle (invite → accept → active → end) and the score;
/// clients only invite/answer/end and render what the engine broadcasts.
///
/// These calls ride the ENGINE (in-room) host — the same client the stage/ban/
/// role APIs use — authenticated with the per-user bearer, so the engine verifies
/// the acting host cryptographically. Rooms are referenced by ROOM NAME (the
/// public identifier the kit holds); the engine resolves rows internally.
///
/// NOTE: there is deliberately no `score` method here. Scoring is server-side
/// only (`X-App-Secret`, from the integrator backend on contribution events); a bearer
/// caller is rejected 403 by the engine. A client that could post points could
/// rig the battle.
class UTDPkApi {
  final UTDApiClient _client;

  UTDPkApi(this._client);

  /// Invite [targetRoomName]'s host to battle [roomName]'s host. The caller must
  /// be [roomName]'s verified host. On success the engine signals the target host
  /// (a `pk.invitation` / `_pk_invitation`) and returns the created battle
  /// (status `inviting`).
  ///
  /// POST /api/v1/pk
  Future<Map<String, dynamic>> invite({
    required String roomName,
    required String targetRoomName,
    int? durationSeconds,
    Map<String, dynamic>? metadata,
  }) {
    return _client.post('/api/v1/pk', data: {
      'room_name': roomName,
      'target_room_name': targetRoomName,
      if (durationSeconds != null) 'duration_seconds': durationSeconds,
      if (metadata != null) 'metadata': metadata,
    });
  }

  /// The invited host accepts. The engine activates the battle, mints BOTH
  /// cross-room tokens (pushes A theirs over the data/WS rail, returns B theirs
  /// here), and starts the clock. The response is the active battle PLUS this
  /// host's `cross_room_token` / `cross_room_url` / `cross_room_name`.
  ///
  /// POST /api/v1/pk/:battleId/accept
  Future<Map<String, dynamic>> accept({required String battleId}) {
    return _client.post('/api/v1/pk/$battleId/accept');
  }

  /// The invited host declines a pending invite.
  ///
  /// POST /api/v1/pk/:battleId/reject
  Future<Map<String, dynamic>> reject({required String battleId}) {
    return _client.post('/api/v1/pk/$battleId/reject');
  }

  /// The inviting host withdraws a pending invite (before it is answered).
  ///
  /// POST /api/v1/pk/:battleId/cancel
  Future<Map<String, dynamic>> cancel({required String battleId}) {
    return _client.post('/api/v1/pk/$battleId/cancel');
  }

  /// Either participating host ends an active battle early. The engine computes
  /// the winner and broadcasts `_pk_update` (terminal) to both rooms.
  ///
  /// POST /api/v1/pk/:battleId/end
  Future<Map<String, dynamic>> end({required String battleId}) {
    return _client.post('/api/v1/pk/$battleId/end');
  }

  /// Re-fetch this host's cross-room token — the fallback when the WS push of
  /// `_pk_accepted` was missed (host A), or when a host rejoins mid-battle after
  /// an app restart. Returns `{ battle_id, cross_room_token, cross_room_url,
  /// cross_room_name }`.
  ///
  /// GET /api/v1/pk/:battleId/token
  Future<Map<String, dynamic>> crossRoomToken({required String battleId}) {
    return _client.get('/api/v1/pk/$battleId/token');
  }

  /// The live battle touching [roomName], if any — the kit calls this on join so
  /// a late-joining audience renders an in-progress battle. Returns
  /// `{ battle: {...} }` or `{ battle: null }`.
  ///
  /// GET /api/v1/pk/room/:roomName
  Future<Map<String, dynamic>> roomState({required String roomName}) {
    return _client.get('/api/v1/pk/room/$roomName');
  }

  /// Fetch a single battle's state by id.
  ///
  /// GET /api/v1/pk/:battleId
  Future<Map<String, dynamic>> get({required String battleId}) {
    return _client.get('/api/v1/pk/$battleId');
  }

  /// Enter the random-match queue (or pair instantly when a host is already
  /// waiting). 202 `{status: waiting}` = queued — a `_pk_matched` push (or
  /// `_pk_match_timeout`) follows. 200 with a full battle + `cross_room_*` =
  /// paired instantly (the battle is already ACTIVE).
  ///
  /// POST /api/v1/pk/match
  Future<Map<String, dynamic>> requestMatch({
    required String roomName,
    int? durationSeconds,
  }) {
    return _client.post('/api/v1/pk/match', data: {
      'room_name': roomName,
      if (durationSeconds != null) 'duration_seconds': durationSeconds,
    });
  }

  /// Leave the random-match queue. Idempotent — returns `{status: cancelled}`
  /// or `{status: not_queued}` (a concurrent pairing simply wins).
  ///
  /// DELETE /api/v1/pk/match?room_name=...
  Future<Map<String, dynamic>> cancelMatch({required String roomName}) {
    return _client.delete('/api/v1/pk/match',
        queryParameters: {'room_name': roomName});
  }
}