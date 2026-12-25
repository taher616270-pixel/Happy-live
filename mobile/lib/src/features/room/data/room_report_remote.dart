import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/room_end_points.dart';

/// `POST rooms/report-user`: the reported person, the room, the kind (a key), the words, and a picture when one is attached.
/// Answers the server's own sentence; a refusal throws. The network is handed in, so a test can see the path and the fields.
class RoomReportApi {
  RoomReportApi([ApiClient? api]) : _api = api ?? ApiClient();

  final ApiClient _api;

  Future<String> send({
    required String userId,
    required String roomId,
    required String kind,
    required String details,
    String? imagePath,
  }) async {
    final fields = <String, dynamic>{
      'id': userId,
      'room_id': roomId,
      'type_report': kind,
      'report_content': details,
    };
    if (imagePath != null && imagePath.isNotEmpty) {
      fields['image'] = await MultipartFile.fromFile(imagePath, filename: imagePath.split('/').last);
    }
    final result = await _api.post(RoomEndPoints.reportUser, data: FormData.fromMap(fields));
    return result.fold((failure) => throw failure, (response) => '${response.data['message']}');
  }
}

/// The sheet's default sender.
Future<String> sendRoomReport({
  required String userId,
  required String roomId,
  required String kind,
  required String details,
  String? imagePath,
}) =>
    RoomReportApi().send(userId: userId, roomId: roomId, kind: kind, details: details, imagePath: imagePath);
