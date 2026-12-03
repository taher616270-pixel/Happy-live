import 'package:general/src/features/chats/chats_end_points.dart';
import 'package:general/src/core/network/dio_factory.dart';

class ShareKeySettings {
  ShareKeySettings(this._dio);

  final DioFactory _dio;
  String? _sharedKey;
  Future<String?>? _inflight;

  Future<String?> sharedKey() {
    final cached = _sharedKey;
    if (cached != null) return Future.value(cached);
    return _inflight ??= _fetch().whenComplete(() => _inflight = null);
  }

  Future<String?> refresh() {
    _sharedKey = null;
    return sharedKey();
  }

  void clear() {
    _sharedKey = null;
    _inflight = null;
  }

  Future<String?> _fetch() async {
    try {
      final response = await _dio.get(ChatsEndPoints.userAppSetting);
      final body = response.data;
      final data = body is Map ? body['data'] : null;
      final key = data is Map ? data['shared_key'] : null;
      if (key is String && key.isNotEmpty) _sharedKey = key;
      return _sharedKey;
    } catch (_) {
      return null;
    }
  }
}
