import 'package:dio/dio.dart';
import 'package:general/src/core/network/dio_factory.dart';
import 'package:general/src/features/chats/data/engine/chat_http.dart';

class DioRealtimeHttp implements RealtimeHttp {
  DioRealtimeHttp(this._dio);

  final DioFactory _dio;

  @override
  Future<Response<dynamic>> get(String path) => _dio.get(path);

  @override
  Future<Response<dynamic>> post(
    String path, {
    dynamic data,
    Map<String, dynamic>? headers,
  }) =>
      _dio.post(path, data: data, headers: headers);

  @override
  Future<Response<dynamic>> put(
    String path, {
    dynamic data,
    Map<String, dynamic>? headers,
  }) =>
      _dio.put(path, data: data, headers: headers);
}
