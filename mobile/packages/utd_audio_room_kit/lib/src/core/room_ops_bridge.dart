import 'package:utd_stream_sdk/utd_stream_sdk.dart' as sdk;

import '../api/utd_api_client.dart';

/// The kit's Dio client as the SDK's in-room transport (see [sdk.UTDRoomOps]).
///
/// Errors pass through untouched: the kit's public host actions (`changeRole`) have always thrown `DioException`
/// and apps map its status code, so the SDK's exception type is not substituted here.
class UTDKitRoomHttp implements sdk.UTDRoomHttp {
  UTDKitRoomHttp(this._client);

  /// The in-room client, or null until `initApi`.
  final UTDApiClient? Function() _client;

  @override
  Future<Map<String, dynamic>> send(String method, String path, {Map<String, dynamic>? body, Map<String, dynamic>? query}) {
    final c = _client();
    if (c == null) throw StateError('initApi() must be called before in-room actions');
    switch (method) {
      case 'GET':
        return c.get(path, queryParameters: query);
      case 'PUT':
        return c.put(path, data: body);
      case 'DELETE':
        return c.delete(path, data: body);
      default:
        return c.post(path, data: body);
    }
  }
}
