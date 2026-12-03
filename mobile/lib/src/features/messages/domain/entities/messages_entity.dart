import 'package:general/src/features/chats/common/link_preview.dart';
import 'package:general/src/features/chats/common/message_state.dart';
import 'dart:io';

import 'package:general/src/core/index.dart';

class MessagesEntity extends Equatable {
  final int? id;
  final String? clientKey;
  final int? userId;
  final int? chatId;
  final String? status;
  final String? type;
  final String? message;
  final String? createdAt;
  final bool? senderDeleted;
  final bool? receiverDeleted;
  final AlbumsEntity? albums;
  final List<ReactEntity>? reacts;
  final ReplayEntity? replay;
  final MessageState messageState;
  final bool forwarded;
  final bool edited;

  /// The card of the link in the text, as the server wrote it; null for none.
  final LinkPreview? linkPreview;
  final int? serverSeq;

  const MessagesEntity({
    this.id,
    this.clientKey,
    this.userId,
    this.chatId,
    this.status,
    this.type,
    this.message,
    this.createdAt,
    this.senderDeleted,
    this.receiverDeleted,
    this.albums,
    this.reacts,
    this.replay,
    this.messageState = MessageState.loading,
    this.forwarded = false,
    this.edited = false,
    this.linkPreview,
    this.serverSeq,
  });

  @override
  List<Object?> get props => [
        id,
        clientKey,
        userId,
        chatId,
        status,
        type,
        message,
        createdAt,
        senderDeleted,
        receiverDeleted,
        albums,
        reacts,
        replay,
        messageState,
        forwarded,
        edited,
        linkPreview,
        serverSeq,
      ];

  MessagesEntity copyWith({
    int? id,
    String? clientKey,
    int? userId,
    String? status,
    String? type,
    String? message,
    String? createdAt,
    bool? senderDeleted,
    bool? receiverDeleted,
    AlbumsEntity? albums,
    List<ReactEntity>? reacts,
    ReplayEntity? replay,
    MessageState? messageState,
    bool? forwarded,
    bool? edited,
    LinkPreview? linkPreview,
    int? serverSeq,
  }) {
    return MessagesEntity(
      serverSeq: serverSeq ?? this.serverSeq,
      messageState: messageState ?? this.messageState,
      forwarded: forwarded ?? this.forwarded,
      edited: edited ?? this.edited,
      linkPreview: linkPreview ?? this.linkPreview,
      id: id ?? this.id,
      clientKey: clientKey ?? this.clientKey,
      userId: userId ?? this.userId,
      status: status ?? this.status,
      type: type ?? this.type,
      message: message ?? this.message,
      createdAt: createdAt ?? this.createdAt,
      senderDeleted: senderDeleted ?? this.senderDeleted,
      receiverDeleted: receiverDeleted ?? this.receiverDeleted,
      albums: albums ??
          this.albums?.copyWith(
                id: albums?.id ?? this.albums?.id,
                userId: albums?.userId ?? this.albums?.userId,
                file: albums?.file ?? this.albums?.file,
                type: albums?.type ?? this.albums?.type,
                isLocal: albums?.isLocal ?? this.albums?.isLocal,
              ),
      reacts: reacts ?? this.reacts,
      replay: replay ??
          this.replay?.copyWith(
                messageId: replay?.messageId ?? this.replay?.messageId,
                messageUserId:
                    replay?.messageUserId ?? this.replay?.messageUserId,
                message: replay?.message ?? this.replay?.message,
                messageType: replay?.messageType ?? this.replay?.messageType,
                albums: this.replay?.albums,
              ),
    );
  }
}

class AlbumsEntity extends Equatable {
  final int? id;
  final int? userId;
  final String? file;
  final String? type;
  final String? firstFrame;
  final bool isLocal;
  final File? firstFrameFile;
  final String? duration;
  final File? videoFile;

  const AlbumsEntity({
    this.id,
    this.userId,
    this.file,
    this.type,
    this.firstFrame,
    this.isLocal = false,
    this.firstFrameFile,
    this.duration = '',
    this.videoFile,
  });

  AlbumsEntity copyWith({
    int? id,
    int? userId,
    String? file,
    String? type,
    String? firstFrame,
    bool? isLocal,
    String? duration,
    File? firstFrameFile,
    File? videoFile,
  }) {
    return AlbumsEntity(
      id: id ?? this.id,
      userId: userId ?? this.userId,
      file: file ?? this.file,
      type: type ?? this.type,
      firstFrame: firstFrame ?? this.firstFrame,
      isLocal: isLocal ?? this.isLocal,
      duration: duration ?? this.duration,
      firstFrameFile: firstFrameFile ?? this.firstFrameFile,
      videoFile: videoFile ?? this.videoFile,
    );
  }

  @override
  List<Object?> get props => [
        id,
        userId,
        file,
        type,
        firstFrame,
        isLocal,
        firstFrameFile,
        duration,
        videoFile
      ];
}

class ReactEntity extends Equatable {
  final int? id;
  final UserReactEntity? userReact;
  final String react;

  const ReactEntity({
    this.id,
    this.userReact,
    required this.react,
  });

  ReactEntity copyWith({
    int? id,
    String? react,
  }) {
    return ReactEntity(
      id: id ?? this.id,
      userReact: userReact,
      react: react ?? this.react,
    );
  }

  @override
  List<Object?> get props => [id, userReact, react];
}

class UserReactEntity extends Equatable {
  final int userId;
  final String userName;
  final String userImage;
  final bool? hasColorName;

  const UserReactEntity({
    required this.userId,
    required this.userName,
    required this.userImage,
    this.hasColorName,
  });

  @override
  List<Object?> get props => [userId, userName, userImage, hasColorName];
}

class ReplayEntity extends Equatable {
  final int? messageId;
  final int? messageUserId;
  final String? message;
  final String? messageType;
  final AlbumsEntity? albums;

  const ReplayEntity({
    this.messageId,
    this.messageUserId,
    this.message,
    this.messageType,
    this.albums,
  });

  @override
  List<Object?> get props => [
        messageId,
        messageUserId,
        message,
        messageType,
        albums,
      ];

  ReplayEntity copyWith({
    int? messageId,
    int? messageUserId,
    String? message,
    String? messageType,
    AlbumsEntity? albums,
  }) {
    return ReplayEntity(
      messageId: messageId ?? this.messageId,
      messageUserId: messageUserId ?? this.messageUserId,
      message: message ?? this.message,
      messageType: messageType ?? this.messageType,
      albums: albums ?? this.albums,
    );
  }
}
