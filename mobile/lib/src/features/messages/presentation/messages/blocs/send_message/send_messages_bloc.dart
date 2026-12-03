import 'dart:io';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/chats/data/local/tables/chat_tables.dart'
    show MessageContentType;
import 'package:general/src/features/chats/common/link_preview.dart';
import 'package:general/src/features/chats/data/engine/chat_repository.dart';
import 'package:general/src/features/chats/data/engine/in_app_chat_notifier.dart';
import 'package:general/src/features/messages/messages.dart';

part 'send_messages_event.dart';

part 'send_messages_state.dart';

class SendMessagesBloc extends Bloc<BaseSendMessagesEvent, SendMessagesState> {
  final ChatRepository _chatRepo;

  SendMessagesBloc(
    this._chatRepo,
  ) : super(
          const SendMessagesState(),
        ) {
    on<SendMessagesEvent>(_sendMessageEvent);
    on<SendPickedMediaEvent>(_sendPickedMediaEvent);
  }

  Future<void> _sendMessageEvent(
    SendMessagesEvent event,
    Emitter<SendMessagesState> emit,
  ) async {
    final peerId = int.tryParse(event.userId) ?? 0;
    if (peerId <= 0) return;

    final replyToId = int.tryParse('${event.messageId}');

    emit(state.copyWith(reqState: RequestState.loading));

    final int roomLocalId;
    try {
      final ref = await _chatRepo.ensureDmRoomResolved(
        serverRoomId: event.chatId ?? 0,
        peerUserId: peerId,
      );
      roomLocalId = ref.localId;
    } catch (e) {
      emit(state.copyWith(reqState: RequestState.error));
      return;
    }

    try {
      if (event.xFile != null) {
        await _chatRepo.sendMedia(
          roomLocalId: roomLocalId,
          peerUserId: peerId,
          localPath: event.xFile!.path,
          type: MessageContentType.audio,
          duration: event.duration,
          replyToServerMessageId: replyToId,
        );
      } else {
        final body = event.message?.trim();
        if (body == null || body.isEmpty) {
          emit(state.copyWith(reqState: RequestState.loaded));
          return;
        }
        await _chatRepo.send(
          roomLocalId: roomLocalId,
          peerUserId: peerId,
          body: event.message,
          replyToServerMessageId: replyToId,
          linkPreview: event.linkPreview,
          noLinkPreview: event.noLinkPreview,
        );
      }
      emit(state.copyWith(reqState: RequestState.loaded));
    } catch (e) {
      emit(state.copyWith(reqState: RequestState.error));
    }
  }

  /// The reply bar belongs to the chat on screen; a send from a chat the person has left leaves it alone.
  bool _isOpenChat(int peerId) => InAppChatNotifier.instance.activePeerUserId == peerId;

  Future<void> _sendPickedMediaEvent(
    SendPickedMediaEvent event,
    Emitter<SendMessagesState> emit,
  ) async {
    final peerId = int.tryParse(event.userId) ?? 0;
    if (peerId <= 0) return;
    final replyToId =
        int.tryParse('${di<ToggleAppBarBloc>().state.replay?.messageId}');
    try {
      final ref = await _chatRepo.ensureDmRoomResolved(
        serverRoomId: event.chatId ?? 0,
        peerUserId: peerId,
      );
      await _chatRepo.sendMedia(
        roomLocalId: ref.localId,
        peerUserId: peerId,
        localPath: event.file.path,
        type: event.isVideo ? MessageContentType.video : MessageContentType.image,
        thumbLocalPath: event.thumbPath,
        duration: event.duration?.toString(),
        caption: event.caption,
        replyToServerMessageId: replyToId,
      );
      if (_isOpenChat(peerId)) di<ToggleAppBarBloc>().add(const InitAppBarEvent());
    } catch (e, s) {
      Methods.recordNonFatal(e, s, reason: 'Sending a picked photo or video failed');
      emit(state.copyWith(reqState: RequestState.error));
    }
  }
}
