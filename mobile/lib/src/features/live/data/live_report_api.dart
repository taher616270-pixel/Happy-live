import 'dart:io';

import 'package:general/src/core/index.dart';
import 'package:general/src/features/live/live_end_points.dart';

/// The one call a report makes: the reported person, the kind, the words, and a picture when the reporter attached one.
class LiveReportApi {
  LiveReportApi(this._dio);

  final DioFactory _dio;

  /// `POST live/reports`; the answer is the server's message in the app's language.
  ResultFuture<String> report({
    required String userId,
    required String type,
    required String details,
    File? image,
  }) {
    return execute<String>(() async {
      final fields = <String, dynamic>{
        'user_id': userId,
        'type': type,
        'details': details,
      };
      if (image != null) {
        fields['image'] = await MultipartFile.fromFile(image.path, filename: image.path.split('/').last);
      }
      final response = await _dio.post(LiveEndPoints.reports, data: FormData.fromMap(fields));
      return response.data['message'] as String;
    });
  }
}
