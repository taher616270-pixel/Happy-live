import 'utd_api_client.dart';

/// REST client of the engine's chat mutes: a host or an admin stops one member writing in a room, and lifts it.
/// `POST /api/v1/rooms/:room_name/chat-mutes` (`{identity, muted}`) on the per-user bearer; the engine answers a host or an admin only.
class UTDChatMuteApi {
  UTDChatMuteApi(this._client);

  final UTDApiClient _client;

  String _path(String roomName) => '/api/v1/rooms/${Uri.encodeComponent(roomName)}/chat-mutes';

  Future<Map<String, dynamic>> setMuted({required String roomName, required String identity, required bool muted}) =>
      _client.post(_path(roomName), data: {'identity': identity, 'muted': muted});

  /// The identities muted now.
  Future<List<String>> list(String roomName) async {
    final res = await _client.get(_path(roomName));
    final rows = res['chat_mutes'];
    return [
      if (rows is List)
        for (final r in rows)
          if (r is Map && r['identity'] is String) r['identity'] as String,
    ];
  }
}
