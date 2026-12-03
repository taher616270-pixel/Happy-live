import 'package:general/src/features/chats/common/time_zone.dart';
import 'package:general/src/features/messages/message_params.dart';
import 'package:general/src/features/chats/chats_end_points.dart';
import 'dart:io';

import 'package:general/src/features/chats/data/engine/media_storage_uploader.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/messages/messages.dart';
import 'package:mime/mime.dart';
import 'package:general/src/features/chats/common/send_video_param.dart';

abstract class BaseMessagesRemoteDataSource implements MediaStorageUploader {
  Future<BaseResponse<String>> sendMessageAll(SendMessageAllPram pram);

  Future<void> closeChat({required int chatId});

  Future<UserStatusEntity> onlineUser({required String userId});

}

class MessagesRemoteDataSourceImp extends BaseMessagesRemoteDataSource {

  final DioFactory _dio;

  MessagesRemoteDataSourceImp(this._dio);

  @override
  Future<BaseResponse<String>> sendMessageAll(SendMessageAllPram pram) async {
    FormData data_;
    data_ = FormData.fromMap({
      "message": pram.message,
      "type": pram.type,
      "image_url": pram.url,
      "except_ids": pram.exceptUsers,
      "users": pram.users,
    });

    final timeZone = await getCurrentTimeZone();
    final response = await _dio.post(
      ChatsEndPoints.sendMessageAll,
      headers: {'tz': timeZone},
      data: data_,
    );
    Map<String, dynamic> jsonData = response.data;

    return BaseResponse<String>.fromJson(
      response.data,
      fromJsonT: (json) => jsonData["data"],
    );
  }

  @override
  Future<void> closeChat({required chatId}) async {
    await _dio.post(
      ChatsEndPoints.closeChat,
    );
  }

  @override
  Future<UserStatusEntity> onlineUser({required userId}) async {
    final response = await _dio.get(
      ChatsEndPoints.userOnline(userId),
    );

    Map<String, dynamic> jsonData = response.data;

    final raw = jsonData['online'];
    return UserStatusEntity(
      online: raw is int ? raw : (int.tryParse('$raw') ?? 0),
      lastSeen: jsonData['last_seen_at']?.toString(),
    );
  }

  @override
  Future<Map<String, String>> getPreSignedUrl(SendVideoParam param) async {
    final fileName = param.video!.path
        .split('/')
        .last
        .replaceAll(RegExp(r'[<>:"/\\|?*]'), '_');
    final int fileSize = param.video!.lengthSync();

    final String fileType = lookupMimeType(param.video!.path) ?? 'unknown';

    final response = await _dio.post(
      ChatsEndPoints.generateUploadChatVideoLink,
      data: {
        "name": fileName,
        "type": fileType,
        "size": fileSize,
      },
    );
    if (response.statusCode != 200) {
      throw Exception('Failed to generate pre-signed URL');
    }

    return {
      'upload_url': response.data['upload_url'],
      'name': response.data['name'],
    };
  }

  @override
  Future<int> uploadFileToStorage(
    SendVideoParam param,
  ) async {
    final File reel = param.video!;
    final String fileType = lookupMimeType(reel.path) ?? 'unknown';
    final int fileSize = reel.lengthSync();
    final fileStream = reel.openRead();

    final options = Options(
      headers: {
        'Content-Type': fileType,
        'Content-Length': fileSize.toString(),
      },
      method: 'PUT',
      sendTimeout: const Duration(minutes: 15),
      receiveTimeout: const Duration(minutes: 2),
    );
    void onSendProgress(int sent, int total) {
      param.onProgress?.call(sent, total);
    }

    final response = await _dio.put(
      param.preSignedUrl!,
      data: fileStream,
      options: options,
      cancelToken: param.cancelToken,
      onSendProgress: onSendProgress,
    );
    return response.statusCode ?? 500;
  }
}
