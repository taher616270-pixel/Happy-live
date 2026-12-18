/// نماذج الشات بنفس حقول عقد API (feature-chat) مع قبول الحقول القديمة.
class ChatConfig {
  const ChatConfig({
    required this.pusherConfigured,
    this.pusherKey = '',
    this.pusherCluster = '',
    this.settings = const {},
    this.supportName = '',
    this.supportAvatarUrl = '',
  });

  final bool pusherConfigured;
  final String pusherKey;
  final String pusherCluster;
  final Map<String, dynamic> settings;
  final String supportName;
  final String supportAvatarUrl;

  int get editWindowMinutes =>
      (settings['editWindowMinutes'] as num?)?.toInt() ?? 0;

  factory ChatConfig.fromJson(Map<String, dynamic> json) {
    final pusher = json['pusher'] is Map
        ? Map<String, dynamic>.from(json['pusher'] as Map)
        : const <String, dynamic>{};
    final support = json['support'] is Map
        ? Map<String, dynamic>.from(json['support'] as Map)
        : const <String, dynamic>{};
    return ChatConfig(
      pusherConfigured: pusher['configured'] == true,
      pusherKey: (pusher['key'] ?? '').toString(),
      pusherCluster: (pusher['cluster'] ?? '').toString(),
      settings: json['settings'] is Map
          ? Map<String, dynamic>.from(json['settings'] as Map)
          : const {},
      supportName: (support['name'] ?? '').toString(),
      supportAvatarUrl: (support['avatarUrl'] ?? '').toString(),
    );
  }
}

class ChatConversation {
  const ChatConversation({
    required this.id,
    required this.kind,
    required this.title,
    required this.displayName,
    required this.otherUserId,
    required this.userCode,
    required this.avatarUrl,
    required this.lastMessage,
    required this.lastMessageAt,
    required this.unreadCount,
    required this.pinnedAt,
    required this.muted,
    this.lastMessageMine = false,
    this.lastMessageDeleted = false,
  });

  final String id;
  final String kind;
  final String title;
  final String displayName;
  final String otherUserId;
  final String userCode;
  final String avatarUrl;
  final String lastMessage;
  final String lastMessageAt;
  final int unreadCount;
  final String? pinnedAt;
  final bool muted;
  final bool lastMessageMine;
  final bool lastMessageDeleted;

  bool get isPinned => pinnedAt != null && pinnedAt!.isNotEmpty;
  bool get isSupport => kind == 'support' || kind == 'official';
  String get name =>
      displayName.isNotEmpty ? displayName : (title.isNotEmpty ? title : 'محادثة');

  factory ChatConversation.fromJson(Map<String, dynamic> json) =>
      ChatConversation(
        id: (json['id'] ?? json['conversationId'] ?? '').toString(),
        kind: (json['kind'] ?? 'direct').toString(),
        title: (json['title'] ?? '').toString(),
        displayName: (json['displayName'] ?? json['name'] ?? '').toString(),
        otherUserId:
            (json['otherUserId'] ?? json['userId'] ?? '').toString(),
        userCode: (json['userCode'] ?? '').toString(),
        avatarUrl: (json['avatarUrl'] ?? '').toString(),
        lastMessage: (json['lastMessage'] ?? '').toString(),
        lastMessageAt:
            (json['lastMessageAt'] ?? json['updatedAt'] ?? '').toString(),
        unreadCount: (json['unreadCount'] as num?)?.toInt() ?? 0,
        pinnedAt: json['pinnedAt']?.toString(),
        muted: json['muted'] == true,
        lastMessageMine: json['lastMessageMine'] == true ||
            json['lastMessageSenderIsMe'] == true,
        lastMessageDeleted: json['lastMessageDeleted'] == true,
      );

  Map<String, dynamic> toMap() => {
        'id': id,
        'kind': kind,
        'title': title,
        'displayName': displayName,
        'otherUserId': otherUserId,
        'userCode': userCode,
        'avatarUrl': avatarUrl,
        'lastMessage': lastMessage,
        'lastMessageAt': lastMessageAt,
        'unreadCount': unreadCount,
        'pinnedAt': pinnedAt,
        'muted': muted,
      };
}

class ChatReaction {
  const ChatReaction({required this.emoji, required this.userId});
  final String emoji;
  final String userId;
  factory ChatReaction.fromJson(Map<String, dynamic> json) => ChatReaction(
        emoji: (json['emoji'] ?? '').toString(),
        userId: (json['userId'] ?? '').toString(),
      );
}

enum ChatSendState { sent, sending, failed }

class ChatMessage {
  const ChatMessage({
    required this.id,
    required this.senderId,
    required this.senderName,
    required this.senderAvatar,
    required this.kind,
    required this.text,
    required this.mediaUrl,
    required this.serverSeq,
    required this.clientKey,
    required this.replyToId,
    required this.createdAt,
    this.editedAt,
    this.deletedForAllAt,
    this.reactions = const [],
    this.sendState = ChatSendState.sent,
  });

  final String id;
  final String senderId;
  final String senderName;
  final String senderAvatar;
  final String kind;
  final String text;
  final String mediaUrl;
  final int? serverSeq;
  final String clientKey;
  final String? replyToId;
  final DateTime? createdAt;
  final String? editedAt;
  final String? deletedForAllAt;
  final List<ChatReaction> reactions;
  final ChatSendState sendState;

  bool get isDeleted => deletedForAllAt != null && deletedForAllAt!.isNotEmpty;
  bool get isEdited => editedAt != null && editedAt!.isNotEmpty;
  bool get isImage => kind == 'image' || mediaUrl.isNotEmpty;

  ChatMessage copyWith({
    String? id,
    int? serverSeq,
    String? text,
    String? editedAt,
    String? deletedForAllAt,
    List<ChatReaction>? reactions,
    ChatSendState? sendState,
  }) =>
      ChatMessage(
        id: id ?? this.id,
        senderId: senderId,
        senderName: senderName,
        senderAvatar: senderAvatar,
        kind: kind,
        text: text ?? this.text,
        mediaUrl: mediaUrl,
        serverSeq: serverSeq ?? this.serverSeq,
        clientKey: clientKey,
        replyToId: replyToId,
        createdAt: createdAt,
        editedAt: editedAt ?? this.editedAt,
        deletedForAllAt: deletedForAllAt ?? this.deletedForAllAt,
        reactions: reactions ?? this.reactions,
        sendState: sendState ?? this.sendState,
      );

  factory ChatMessage.fromJson(Map<String, dynamic> json) {
    final rawDate = json['createdAt'] ?? json['created_at'];
    DateTime? created;
    if (rawDate is num) {
      final v = rawDate.toInt();
      created = DateTime.fromMillisecondsSinceEpoch(
        v.abs() < 1000000000000 ? v * 1000 : v,
        isUtc: true,
      ).toLocal();
    } else if (rawDate != null) {
      created = DateTime.tryParse(rawDate.toString())?.toLocal();
    }
    return ChatMessage(
      id: (json['id'] ?? '').toString(),
      senderId: (json['senderId'] ?? json['sender_id'] ?? '').toString(),
      senderName: (json['senderName'] ?? '').toString(),
      senderAvatar: (json['senderAvatar'] ?? '').toString(),
      kind: (json['kind'] ?? json['type'] ?? 'text').toString(),
      text: (json['text'] ?? json['body'] ?? json['message'] ?? '').toString(),
      mediaUrl: (json['mediaUrl'] ?? json['imageUrl'] ?? '').toString(),
      serverSeq: (json['serverSeq'] as num?)?.toInt(),
      clientKey: (json['clientKey'] ?? '').toString(),
      replyToId: json['replyToId']?.toString(),
      createdAt: created,
      editedAt: json['editedAt']?.toString(),
      deletedForAllAt: json['deletedForAllAt']?.toString(),
      reactions: (json['reactions'] as List? ?? const [])
          .whereType<Map>()
          .map((e) => ChatReaction.fromJson(Map<String, dynamic>.from(e)))
          .toList(growable: false),
    );
  }

  Map<String, dynamic> toJson() => {
        'id': id,
        'senderId': senderId,
        'senderName': senderName,
        'senderAvatar': senderAvatar,
        'kind': kind,
        'text': text,
        'mediaUrl': mediaUrl,
        'serverSeq': serverSeq,
        'clientKey': clientKey,
        'replyToId': replyToId,
        'createdAt': createdAt?.toUtc().toIso8601String(),
        'editedAt': editedAt,
        'deletedForAllAt': deletedForAllAt,
        'reactions': [
          for (final r in reactions) {'emoji': r.emoji, 'userId': r.userId}
        ],
      };
}

class ChatApiException implements Exception {
  const ChatApiException(this.message, {this.status = 0, this.code = ''});
  final String message;
  final int status;
  final String code;
  bool get needsPusher => code == 'chat_needs_pusher' || status == 503;
  @override
  String toString() => message;
}
