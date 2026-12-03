import 'package:general/src/core/index.dart';
import 'package:general/src/features/layout/notifications/app_messages_entity.dart';

// MessageDataEntity
class SystemAndOfficialMessagesModel extends SystemAndOfficialMessagesEntity {

  const SystemAndOfficialMessagesModel({
    required super.title,
    required super.img,
    required super.content,
    required super.url,
    required super.created,
    super.createdAt,
    required super.updated,
    required super.id,
    required super.userId,
    required super.type,
    required super.fromUserId,
    super.isRead,
    super.kind,
    super.payload,
  });

  factory SystemAndOfficialMessagesModel.fromJson(Map<String, dynamic> jsonData) =>
      SystemAndOfficialMessagesModel(
        title: parseValue<String>(jsonData['title'], ""),
        type: parseValue<int>(jsonData['type'], 0),
        content: parseValue<String>(jsonData['content'], ""),
        createdAt: Methods.parseDeviceZoned(parseValue<String>(jsonData['created_at'], "")),
        created: Methods.deviceZonedToText(
          parseValue<String>(jsonData['created_at'], ""),
        ),
        updated: parseValue<String>(jsonData['updated_at'], ""),
        url: parseValue<String>(jsonData['url'], ""),
        userId: parseValue<int>(jsonData['user_id'], 0),
        id: parseValue<int>(jsonData['id'], 0),
        img: parseValue<String>(jsonData['img'], ""),
        fromUserId: parseValue<int>(jsonData['from_user_id'], 0),
        isRead: parseValue<bool>(jsonData['is_read'], true),
        kind: jsonData['kind'] is String ? jsonData['kind'] as String : '',
        payload: jsonData['data'] is Map
            ? Map<String, dynamic>.from(jsonData['data'] as Map)
            : const <String, dynamic>{},
      );


}
