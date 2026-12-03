import 'package:dio/dio.dart';

abstract class RealtimeHttp {
  Future<Response<dynamic>> get(String path);

  Future<Response<dynamic>> post(
    String path, {
    dynamic data,
    Map<String, dynamic>? headers,
  });

  /// The route of an edit.
  Future<Response<dynamic>> put(
    String path, {
    dynamic data,
    Map<String, dynamic>? headers,
  });
}
