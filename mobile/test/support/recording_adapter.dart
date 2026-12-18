import 'dart:convert';
import 'dart:typed_data';

import 'package:dio/dio.dart';

/// Answers every request with [status]/[body] and keeps what was asked, so a test can read the exact
/// request the app sends.
class RecordingAdapter implements HttpClientAdapter {
  RecordingAdapter({this.status = 200, this.body = const {'ok': true}});

  final int status;
  final Object body;
  final seen = <RequestOptions>[];
  final bodies = <Object?>[];

  @override
  Future<ResponseBody> fetch(RequestOptions options, Stream<Uint8List>? requestStream, Future<void>? cancelFuture) async {
    seen.add(options);
    bodies.add(options.data);
    return ResponseBody.fromString(jsonEncode(body), status, headers: {
      Headers.contentTypeHeader: [Headers.jsonContentType],
    });
  }

  @override
  void close({bool force = false}) {}
}
