part of 'send_messages_bloc.dart';

abstract class BaseSendMessagesEvent extends Equatable {
  const BaseSendMessagesEvent();

  @override
  List<Object?> get props => [];
}

final class SendMessagesEvent extends BaseSendMessagesEvent {
  final String userId;

  final int? chatId;
  final String? messageId;
  final String? message;
  final File? xFile;
  final bool? isNotFriend;
  final String? duration;

  /// The card the composer showed for the first link of [message], and whether the person removed it (the server then writes none).
  final LinkPreview? linkPreview;
  final bool noLinkPreview;

  const SendMessagesEvent({
    required this.userId,
    required this.messageId,
    this.chatId,
    this.message,
    this.duration,
    this.xFile,
    this.isNotFriend,
    this.linkPreview,
    this.noLinkPreview = false,
  });

  @override
  List<Object?> get props =>
      [
        userId,
        chatId,
        isNotFriend,
        messageId,
        message,
        xFile,
        duration
      ];
}

final class SendPickedMediaEvent extends BaseSendMessagesEvent {
  final String userId;

  final int? chatId;
  final File file;
  final bool isVideo;
  final String? caption;

  final String? thumbPath;
  final Duration? duration;

  const SendPickedMediaEvent({
    required this.userId,
    required this.file,
    required this.isVideo,
    this.chatId,
    this.caption,
    this.thumbPath,
    this.duration,
  });

  @override
  List<Object?> get props =>
      [userId, chatId, file, isVideo, caption, thumbPath, duration];
}
