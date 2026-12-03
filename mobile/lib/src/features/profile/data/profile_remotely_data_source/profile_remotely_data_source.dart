import 'dart:io';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:general/src/features/profile/domain/entities/profile_params.dart';
import 'package:general/src/features/profile/profile_end_points.dart';
import 'package:general/src/features/profile/profile.dart';

import '../../../../core/index.dart';

abstract class BaseProfileRemotelyDataSource {








  Future<BaseResponse<String>> replaceCoverImage({required ReplaceCoverImageParametersUC params});

  Future<BaseResponse<MyDataModel>> addInfo({required ProfileInfoParams params});

}

/// Photos go up over a slow line: the send gets minutes, not the thirty seconds a plain request has.
Options get _uploadOptions =>
    Options(method: 'POST', sendTimeout: const Duration(minutes: 3), receiveTimeout: const Duration(minutes: 3));

class ProfileRemotelyDataSource extends BaseProfileRemotelyDataSource {
  final DioFactory dioFactory;

  ProfileRemotelyDataSource({required this.dioFactory});



















  @override
  Future<BaseResponse<MyDataModel>> addInfo({required params}) async {
    final FormData data;
    String? notificationId;

    // 🔔 Try getting FCM token
    try {
      notificationId = await FirebaseMessaging.instance.getToken();
      Methods.printLog("FCM token fetched: $notificationId");
    } catch (error, s) {
      Methods.printLog("Error getting FCM token: $error");
      Methods.printLog("StackTrace: $s");
    }

    final List<MapEntry<String, MultipartFile>> extraFiles = [];
    for (final entry in params.extraFiles) {
      try {
        extraFiles.add(
            MapEntry(entry.key, await MultipartFile.fromFile(entry.value.path)));
      } catch (e) {
        Methods.printLog("Failed to add file: ${entry.value.path} -> $e");
      }
    }

    final File? file = params.image;
    data = FormData.fromMap({
      'bio': params.bio,
      if (file != null) "image": await MultipartFile.fromFile(file.path, filename: file.path.split('/').last),
      'name': params.name,
      if (params.gender != null) "gender": params.gender,
      // A push token that could not be read is not sent at all: an empty one would wipe the token the server holds.
      if (notificationId != null && notificationId.isNotEmpty) 'notification_id': notificationId,
      ...params.extraFields,
    });

    data.files.addAll(extraFiles);

    Response response;
    try {
      response = await dioFactory.post(
        ProfileEndPoints.addInfo,
        data: data,
        options: _uploadOptions,
      );
    } catch (e, s) {
      Methods.printLog("Dio POST request failed: $e");
      Methods.printLog("StackTrace: $s");
      rethrow;
    }

    try {
      final parsedResponse = BaseResponse<MyDataModel>.fromJson(
        response.data,
        fromJsonT: (json) => MyDataModel.fromJson(json),
      );
      return parsedResponse;
    } catch (e, s) {
      Methods.printLog("Error parsing BaseResponse: $e");
      Methods.printLog("StackTrace: $s");
      rethrow;
    }
  }

  @override
  Future<BaseResponse<String>> replaceCoverImage({required ReplaceCoverImageParametersUC params}) async {
    final data = FormData.fromMap({
      "new_multi_image": await MultipartFile.fromFile(params.newImage!.path),
    });
    final response = await dioFactory.post(
      ProfileEndPoints.replaceCoverImage(params.previousImageId!.toString()),
      data: data,
      options: _uploadOptions,
    );
    return BaseResponse.fromJson(response.data);
  }
  
}
