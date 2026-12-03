import 'package:general/src/features/chats/common/send_video_param.dart';

abstract class MediaStorageUploader {
  Future<Map<String, String>> getPreSignedUrl(SendVideoParam param);

  Future<int> uploadFileToStorage(SendVideoParam param);
}
