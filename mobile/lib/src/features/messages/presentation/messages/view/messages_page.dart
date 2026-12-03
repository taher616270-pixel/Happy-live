import 'package:general/src/features/chats/presentation/share/forward_sheet.dart';
import 'package:general/src/features/messages/stranger_message_cap.dart';
import 'package:general/src/features/chats/common/chat_text.dart';
import 'package:general/src/features/chats/common/message_edit.dart';
import 'package:general/src/features/chats/data/engine/message_editor.dart';
import 'package:general/src/features/chats/common/link_preview_draft.dart';
import 'package:general/src/features/chats/presentation/link_preview_widgets.dart';
import 'package:general/src/features/chats/data/local/app_database.dart' show Message;
import 'package:general/src/features/chats/data/local/tables/chat_tables.dart' as tables;
import 'package:general/src/features/messages/data/mappers/drift_message_mapper.dart';
import 'package:general/src/features/chats/common/message_clock.dart';
import 'package:general/src/features/messages/presentation/messages/view/widgets/unsupported_message_bubble.dart';
import 'package:general/src/features/chats/common/message_content_type.dart';
import 'package:general/src/features/chats/common/messages_parameter.dart';
import 'package:general/src/features/messages/messages_connectivity.dart';
import 'package:general/src/features/messages/messages_durations.dart';
import 'package:general/src/features/chats/common/message_state.dart';
import 'package:general/src/features/chats/chat_strings.dart';
import 'package:general/src/features/messages/presentation/messages/view/chat_gift_transport.dart';
import 'package:general/src/features/messages/presentation/messages/view/chat_screen_rules.dart';
import 'package:general/src/features/chats/common/share_wire.dart';
import 'package:general/src/features/messages/presentation/messages/view/widgets/media_download_gate.dart';
import 'package:general/src/features/chats/chat_report.dart';
import 'package:general/src/features/messages/messages_parameter_extras.dart';
import 'package:general/src/features/chats/presentation/chat_day_separator.dart';
import 'package:general/src/features/messages/messages_strings.dart';
import 'package:general/src/features/messages/domain/fetch_messages_params.dart';
import 'package:general/src/features/chats/chats_constants.dart';
import 'dart:async';
import 'dart:io';
import 'dart:math' as math;
import 'package:flutter/gestures.dart' show GestureBinding, PointerDownEvent, PointerEvent;

import 'package:flutter/rendering.dart';
import 'package:general/src/core/utils/permission_request.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/chats/data/engine/realtime_client.dart';
import 'package:general/src/features/chats/data/local/daos/rooms_dao.dart';
import 'package:general/src/features/messages/presentation/messages/view/widgets/peer_typing_builder.dart';
import 'package:general/src/features/messages/presentation/messages/view/widgets/opens_full_profile.dart';
import 'package:general/src/features/chats/api.dart' show ChatAvatarStatus, chatAvatarStatusSlot;
import 'package:general/src/features/chats/data/engine/in_app_chat_notifier.dart';
import 'package:general/src/features/chats/common/relative_time.dart';
import 'package:general/src/features/chats/chats.dart';
import 'package:general/src/features/chats/presentation/chats/view/widgets/friendship_bar.dart';
import 'package:general/src/features/messages/messages.dart';
import 'package:general/src/features/messages/presentation/messages/blocs/make_react/react_controller.dart';
import 'package:general/src/features/messages/presentation/messages/view/components/messages/deleted_message_body.dart';
import 'package:general/src/features/messages/presentation/messages/view/widgets/pagination_loading_widget.dart';
import 'package:general/src/features/messages/presentation/messages/view/widgets/show_delete_dialog.dart';
import 'package:video_player/video_player.dart';
import 'package:general/src/features/chats/data/engine/chat_repository.dart';
import 'package:general/src/features/chats/data/engine/media_upload_progress.dart';
import 'package:general/src/features/chats/data/engine/chat_media_store.dart';
import 'package:general/src/features/chats/common/media_auto_download_prefs.dart';
import 'package:general/src/features/messages/presentation/media_preview/video_frames.dart';
import 'package:general/src/features/messages/presentation/media_preview/media_preview_screen.dart';
import 'package:file_picker/file_picker.dart';
import 'package:reaction_askany/models/emotions.dart';
import 'package:skeletonizer/skeletonizer.dart';
import 'package:voice_message_package/voice_message_package.dart';
import 'package:general/src/features/messages/presentation/messages/view/widgets/voice_playback_source.dart';
import 'package:general/src/features/chats/common/voice_playback.dart';
import 'package:general/src/features/messages/presentation/messages/view/conversation_jump.dart';
import 'package:general/src/features/messages/presentation/messages/view/unread_divider.dart';
import 'package:general/src/features/messages/presentation/messages/view/conversation_scroll_keeper.dart';

import '../blocs/text_field_bloc/text_field__bloc.dart';

part 'components/app_bar/normal_app_bar_body.dart';

part 'components/app_bar/selected_app_bar_body.dart';

part 'components/messages/media_picker.dart';

part 'components/messages/card_message_body.dart';



part 'widgets/failed_send_row.dart';

part 'widgets/message_image_and_text_widget.dart';

part 'widgets/message_image_widget.dart';

part 'widgets/message_text_widget.dart';

part 'widgets/message_video_widget.dart';

part 'widgets/message_voice_widget.dart';

part 'widgets/conversation_message_bubble.dart';
part 'widgets/message_actions_bar.dart';

part 'widgets/message_shell.dart';
part 'widgets/upload_overlay.dart';


const int kMaxMessageLength = ChatsConstants.maxMessageLength;

enum _ChatMenuAction { viewProfile, block, report, delete }

class MessagesPage extends StatefulWidget {
  final MessagesParameter params;

  const MessagesPage({super.key, required this.params});

  @override
  State<MessagesPage> createState() => _MessagesPageState();
}

class _MessagesPageState extends State<MessagesPage> with RouteAware {
  final FetchMessagesBloc _messagesBloc = di<FetchMessagesBloc>();

  void _reload() {
    _messagesBloc.add(
      FetchMessagesEvent(
        params: FetchMessagesParamsUC(userId: widget.params.userId, chatId: widget.params.conversationId),
        isFirstPage: true,
        isLoading: false,
      ),
    );
  }

  /// The pull on the failed or empty panel: it ends when the conversation has been read again, so the circle stays that long.
  Future<void> _reloadAndWait() async {
    final done = _messagesBloc.stream
        .firstWhere((s) => !s.reqState.isLoading)
        .timeout(const Duration(seconds: 30), onTimeout: () => _messagesBloc.state);
    _reload();
    await done;
  }

  final UnreadScroller _unread = UnreadScroller();

  /// The one way to scroll to a message and light it up (the same as in a group and a channel); the bloc only brings older pages
  /// in until the message is loaded.
  late final ConversationJump _jump = ConversationJump(
    controller: _messagesBloc.state.scrollController,
    indexOf: (id) => _messagesBloc.state.data.indexWhere((m) => m.id == id),
    loadOlder: () {},
    reachedTop: () => true,
  );

  bool _jumping = false;

  void _jumpToReply(int messageId) {
    if (_jumping) return;
    if (_messagesBloc.state.data.any((m) => m.id == messageId)) {
      unawaited(_reachJumpTarget(messageId));
    } else {
      _messagesBloc.add(JumpToMessageEvent(messageId));
    }
  }

  Future<void> _reachJumpTarget(int messageId) async {
    _jumping = true;
    final found = await _jump.to(messageId);
    _jumping = false;
    if (!mounted) return;
    if (!found) AppToast.warning(context, ChatStrings.messageNotFound.tr());
    _messagesBloc.add(const ClearJumpTargetEvent());
  }

  @override
  void initState() {
    final activePeer = int.tryParse(widget.params.userId);
    if (activePeer != null) {
      InAppChatNotifier.instance.setActivePeer(activePeer);
    }
    _messagesBloc.add(
      FetchMessagesEvent(
        params: FetchMessagesParamsUC(
          userId: widget.params.userId,
          chatId: widget.params.conversationId,
          messageIdToMove: widget.params.messageIdToMove,
        ),
        isFirstPage: true,
      ),
    );
    _messagesBloc.add(
      AddListenerEvent(
        params: FetchMessagesParamsUC(
          userId: widget.params.userId,
        ),
      ),
    );
    super.initState();
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final route = ModalRoute.of(context);
    if (route is PageRoute) navigatorObserver.subscribe(this, route);
  }

  @override
  void didPopNext() {
    final activePeer = int.tryParse(widget.params.userId);
    if (activePeer != null) {
      InAppChatNotifier.instance.setActivePeer(activePeer);
    }
    super.didPopNext();
  }

  @override
  void dispose() {
    navigatorObserver.unsubscribe(this);
    _jump.dispose();
    InAppChatNotifier.instance
        .clearActivePeerIfMatches(int.tryParse(widget.params.userId));
    unawaited(VoicePlayerManager().disposeAll());
    di<TextFieldBloc>().cancelRecord();
    di<ToggleAppBarBloc>().add(const InitAppBarEvent());
    _messagesBloc
      ..add(const CloseMessagesEvent())
      ..add(
        RemoveListenerEvent(
          params: FetchMessagesParamsUC(userId: widget.params.userId),
        ),
      );
    super.dispose();
  }

  void _onChatMenuAction(_ChatMenuAction action) {
    final userId = widget.params.userId;
    switch (action) {
      case _ChatMenuAction.viewProfile:
        Methods().userProfileNavigator(context: context, userId: userId);
      case _ChatMenuAction.block:
        askToBlockPeer(context, userId);
      case _ChatMenuAction.report:
        _reportPeer(userId);
      case _ChatMenuAction.delete:
        _confirmClearChat();
    }
  }

  void _confirmClearChat() {
    AppDialog.open(
      context: context,
      builder: (dialogCtx) => AppDialog.animated(
        title: ChatStrings.deleteChatTitle.tr(),
        description: ChatStrings.deleteChatSubTitle.tr(),
        conText: ChatStrings.done.tr(),
        onTap: () async {
          Navigator.pop(dialogCtx);
          final peerId = int.tryParse(widget.params.userId) ?? 0;
          if (peerId > 0) {
            di<DeleteChatBloc>().add(DeleteChatEvent(userId: peerId));
            await di<RoomsDao>().deleteRoomByPeer(peerId);
          }
          if (mounted) Navigator.pop(context);
        },
      ),
    );
  }

  Future<void> _reportPeer(String userId) async {
    final peerId = int.tryParse(userId) ?? 0;
    final roomId = widget.params.conversationId ?? (await di<RoomsDao>().findByPeerUserId(peerId))?.serverRoomId ?? 0;
    if (!mounted || peerId <= 0 || roomId <= 0) return;
    await showChatReportDialog(context, chatRoomId: roomId, userId: peerId, name: widget.params.name);
  }

  Widget _chatOptionsMenu() {
    return IconButton(
      key: const ValueKey('chat_options_button'),
      icon: Icon(Icons.more_vert, color: ColorManager.iconColor, size: 22.h),
      onPressed: _openChatOptions,
    );
  }

  void _openChatOptions() {
    showAppOptionsSheet(
      context,
      options: [
        AppSheetOption(
          icon: Icons.person_outline,
          label: ChatStrings.viewProfile.tr(),
          onTap: () => _onChatMenuAction(_ChatMenuAction.viewProfile),
        ),
        if (ChatScreenRules.forPeer(widget.params.userId).showBlock && canBlockPeer)
          AppSheetOption(
            icon: Icons.block,
            label: ChatStrings.blockUserBtn.tr(),
            danger: true,
            onTap: () => _onChatMenuAction(_ChatMenuAction.block),
          ),
        if (ChatScreenRules.forPeer(widget.params.userId).showReport(reportAvailable: true))
          AppSheetOption(
            icon: Icons.flag_outlined,
            label: ChatStrings.reportUser.tr(),
            onTap: () => _onChatMenuAction(_ChatMenuAction.report),
          ),
        AppSheetOption(
          icon: Icons.delete_outline,
          label: ChatStrings.deleteChatAction.tr(),
          danger: true,
          onTap: () => _onChatMenuAction(_ChatMenuAction.delete),
        ),
      ],
    );
  }

  @override
  Widget build(BuildContext context) {
    return PopScope(
      onPopInvokedWithResult: (didPop, result) async {
        if (di<ToggleAppBarBloc>().state.isToggle == true) {
          di<ToggleAppBarBloc>().add(const ToggleAppBarEvent(isToggle: false));
          return;
        }
      },
      child: BlocBuilder<ToggleAppBarBloc, ToggleAppBarState>(
        bloc: di<ToggleAppBarBloc>(),
        buildWhen: (prev, curr) => prev.isToggle != curr.isToggle,
        builder: (context, __) {
          return Scaffold(
            appBar: __.isToggle == true
                ? _SelectedAppBarBody(bloc: di<ToggleAppBarBloc>())
                : PrivateConversationHeader(params: widget.params, actions: [_chatOptionsMenu()]),
            backgroundColor: ColorManager.scaffoldBgAlt,
            body: ReplyJumpScope(
              onJump: _jumpToReply,
              child: Stack(
              alignment: AlignmentDirectional.bottomEnd,
              children: [
                Column(
                  children: [
                    if (ChatScreenRules.forPeer(widget.params.userId).showFriendshipBar) FriendshipBar(userId: widget.params.userId),
                    BlocConsumer<FetchMessagesBloc, FetchMessagesState>(
                        bloc: _messagesBloc,
                        listenWhen: (prev, curr) =>
                            prev.data != curr.data || prev.jumpMissed != curr.jumpMissed,
                        listener: (context, state) {
                          if (state.jumpMissed) {
                            AppToast.warning(context, ChatStrings.messageNotFound.tr());
                            _messagesBloc.add(const ClearJumpTargetEvent());
                            return;
                          }
                          final target = state.messageIdToMove;
                          if (target != null && !_jumping && state.data.any((m) => m.id == target)) {
                            unawaited(_reachJumpTarget(target));
                          }
                        },
                        buildWhen: (prev, curr) =>
                            prev.reqState != curr.reqState ||
                            prev.data != curr.data ||
                            prev.unreadAfterSeq != curr.unreadAfterSeq ||
                            prev.messageIdToMove != curr.messageIdToMove,
                        builder: (context, state) {
                          final marker = UnreadMarker.find(
                            readSeq: state.unreadAfterSeq,
                            seqs: [for (final m in state.data) m.serverSeq],
                            mine: [for (final m in state.data) Methods.isMe(m.userId.toString())],
                          );
                          if (marker != null && !_unread.done && widget.params.messageIdToMove == null) {
                            WidgetsBinding.instance.addPostFrameCallback((_) =>
                                _unread.reach(state.scrollController, alive: () => mounted));
                          }
                          return Directionality(
                            textDirection: TextDirection.ltr,
                            child: Expanded(
                              child: AppAsyncView(
                                isNeedLoadingWidget: true,
                                reqState: state.reqState == RequestState.empty
                                    ? RequestState.loaded
                                    : state.reqState,
                                title: ChatStrings.noMessages.tr(),
                                subTitle: ChatStrings.noMessagesMsg.tr(),
                                onTap: _reload,
                                onRefresh: _reloadAndWait,
                                child: Skeletonizer(
                                  enabled:
                                      state.reqState == RequestState.loading,
                                  child: ConversationScrollKeeper(
                                    controller: state.scrollController,
                                    indexStep: 2,
                                    keys: [for (final m in state.data) m.clientKey ?? m.id],
                                    newestIsMine: state.data.isNotEmpty && Methods.isMe(state.data.first.userId.toString()),
                                    child: ListenableBuilder(listenable: _jump, builder: (context, _) => ListView.separated(
                                    reverse: true,
                                    scrollCacheExtent:
                                        const ScrollCacheExtent.pixels(600),
                                    padding: context.paddingOnly(bottom: 20),
                                    separatorBuilder: (context, index) =>
                                        20.hBox,
                                    controller: state.scrollController,
                                    itemBuilder: (context, index) {
                                      if (state.reqState ==
                                          RequestState.loading) {
                                        return Container(
                                          margin: context.paddingSymmetric(
                                              vertical: 10),
                                          child: Row(
                                            mainAxisAlignment: index % 2 == 0
                                                ? MainAxisAlignment.end
                                                : MainAxisAlignment.start,
                                            children: [
                                              if (index % 2 != 0)
                                                Container(
                                                  width: 40.w,
                                                  height: 40.h,
                                                  decoration: BoxDecoration(
                                                    color: ColorManager
                                                        .surfaceCardColor,
                                                    shape: BoxShape.circle,
                                                  ),
                                                  margin: context.paddingOnly(
                                                      end: 8),
                                                ),
                                              Container(
                                                width: 200.w,
                                                padding: context.paddingAll(5),
                                                decoration: BoxDecoration(
                                                  color: ColorManager
                                                      .surfaceCardColor,
                                                  borderRadius:
                                                      BorderRadius.circular(AppSpace.xs),
                                                ),
                                                child: Column(
                                                  crossAxisAlignment:
                                                      CrossAxisAlignment.start,
                                                  children: [
                                                    Text(ChatStrings.userNameLabel.tr()),
                                                    Text(ChatStrings.messageFromUserLabel.tr()),
                                                  ],
                                                ),
                                              ),
                                            ],
                                          ),
                                        );
                                      } else {
                                        final currentMessage =
                                            state.data[index];
                                        bool isMe = Methods.isMe(
                                            currentMessage.userId.toString());
                                        final isLastMessage = (index == 0) ||
                                            (state.data[index - 1].userId !=
                                                currentMessage.userId);
                                        final msgId = currentMessage.id;
                                        _jump.built(index);
                                        final jumpKey = _jump.keyFor(msgId);
                                        final messageWidget = KeyedSubtree(
                                          key: ValueKey(msgId),
                                          child: JumpHighlight(
                                            jump: _jump,
                                            messageId: msgId,
                                            child: (currentMessage
                                                                .receiverDeleted ==
                                                            true &&
                                                        currentMessage
                                                                .senderDeleted ==
                                                            true) ||
                                                    (currentMessage
                                                                .senderDeleted ==
                                                            true &&
                                                        isMe)
                                                ? TheDeletedMessage(
                                                    createdAt:
                                                        '${currentMessage.createdAt}',
                                                    userId:
                                                        '${currentMessage.userId}',
                                                    image: widget.params.image,
                                                  )
                                                : CardMessageBody(
                                                    entity: currentMessage,
                                                    params: widget.params,
                                                    nextVoice: index == 0
                                                        ? null
                                                        : VoiceRef.of(state.data[index - 1], EndPoints.getImage),
                                                    isLastMessage:
                                                        isLastMessage,
                                                  ),
                                          ),
                                        );

                                        final isOldest =
                                            index == state.data.length - 1;
                                        final showDay = isOldest ||
                                            !sameLocalDayIso(
                                                currentMessage.createdAt,
                                                state.data[index + 1].createdAt);
                                        final dayLabel = showDay
                                            ? chatDayLabelFromIso(
                                                currentMessage.createdAt)
                                            : null;
                                        final unreadAbove = marker != null && marker.index == index;
                                        if (!showDay && !isOldest && !unreadAbove) {
                                          return RepaintBoundary(
                                              key: jumpKey,
                                              child: messageWidget);
                                        }
                                        return RepaintBoundary(
                                          key: jumpKey,
                                          child: Column(
                                            mainAxisSize: MainAxisSize.min,
                                            children: [
                                              if (isOldest)
                                                const ChatStartIndicator(),
                                              if (dayLabel != null)
                                                ChatDaySeparator(
                                                    label: dayLabel),
                                              if (unreadAbove)
                                                KeyedSubtree(
                                                  key: _unread.key,
                                                  child: UnreadDivider(count: marker.count),
                                                ),
                                              messageWidget,
                                            ],
                                          ),
                                        );
                                      }
                                    },
                                    itemCount:
                                        state.reqState == RequestState.loading
                                            ? 5
                                            : state.data.length,
                                  ))),
                                ),
                              ),
                            ),
                          );
                        }),
                    15.hBox,
                    BlocBuilder<TextFieldBloc, TextFieldStates>(
                      bloc: di<TextFieldBloc>(),
                      buildWhen: (prev, curr) =>
                          prev.isRecording != curr.isRecording ||
                          prev.isPaused != curr.isPaused ||
                          prev.isLocked != curr.isLocked,
                      builder: (context, state) {
                        return _SendMessageFieldBody(
                          parameter: widget.params,
                        );
                      },
                    ),
                  ],
                ),
                Positioned(
                  top: 0,
                  child: BlocBuilder<FetchMessagesBloc, FetchMessagesState>(
                    bloc: _messagesBloc,
                    buildWhen: (prev, curr) =>
                        prev.isPagination != curr.isPagination,
                    builder: (context, state) {
                      return PaginationLoader(
                          isVisible: state.isPagination == true);
                    },
                  ),
                )
              ],
            ),
            ),
          );
        },
      ),
    );
  }

}

/// What the recording button says when the microphone is refused, off or the hold was too short (the chat and the addons).
void showRecordNotice(BuildContext context, RecordNotice? notice) {
  switch (notice) {
    case RecordNotice.micDenied:
      AppToast.error(context, ChatStrings.MicPermission.tr());
    case RecordNotice.micDeniedForever:
      AppConfirmDialog.show(
        context,
        title: ChatStrings.MicPermission.tr(),
        body: ChatStrings.MicPermissionDescription.tr(),
        confirmLabel: ChatStrings.openSettings.tr(),
      ).then((open) {
        if (open) openAppSettings();
      });
    case RecordNotice.startFailed:
      AppToast.error(context, ChatStrings.voiceStartFailed.tr());
    case RecordNotice.micEnabled:
    case RecordNotice.tooShort:
      break;
    case null:
      break;
  }
}

class _SendMessageFieldBody extends StatefulWidget {
  const _SendMessageFieldBody({
    required this.parameter,
  });

  final MessagesParameter parameter;

  @override
  State<_SendMessageFieldBody> createState() => _SendMessageFieldBodyState();
}

class _SendMessageFieldBodyState extends State<_SendMessageFieldBody> {
  late final TextEditingController messageController;
  late final LinkPreviewDraft _linkDraft;

  void _tellTyping() {
    final peer = int.tryParse(widget.parameter.userId);
    if (peer == null || !di.isRegistered<RealtimeClient>()) return;
    unawaited(di<RealtimeClient>().sendTyping(peer));
  }

  @override
  void initState() {
    messageController = TextEditingController();
    _linkDraft = chatLinkDraft(messageController);
    super.initState();
  }

  @override
  void dispose() {
    _linkDraft.dispose();
    messageController.dispose();
    super.dispose();
  }

  Future<void> _handleSendAction() =>
      chatSendAction(sendVoice: _sendRecordedVoice, sendText: _sendTyped);

  Future<void> _sendTyped() async {
    if (widget.parameter.isNotFriend &&
        !widget.parameter.strangerCapExempt) {
      final data = di<FetchMessagesBloc>().state.data;
      final myMessageCount = data
          .where((v) =>
              v.userId.toString() == MyDataModel.getInstance().id.toString())
          .length;
      if (StrangerMessageCap.reached(myMessageCount)) {
        AppToast.error(context, ChatStrings.youHaveReachedLimitMessages.tr());
        return;
      }
    }

    if (messageController.text.length > kMaxMessageLength) {
      AppToast.error(context, ChatStrings.youHaveReachedLimitMessages.tr());
      return;
    }

    if (messageController.text.trim().isEmpty) return;

    final text = messageController.text;
    final replyTo = di<ToggleAppBarBloc>().state.replay?.messageId;
    final link = _linkDraft.take();
    messageController.clear();
    if (!await isCheckInternet()) {
      if (!mounted) return;
      AppToast.error(context, ChatStrings.internetConnection.tr());
      final typed = messageController.text;
      final back = typed.isEmpty ? text : '$text\n$typed';
      messageController.value = TextEditingValue(text: back, selection: TextSelection.collapsed(offset: back.length));
      _linkDraft.restore(link);
      return;
    }
    _message(text, replyTo, link);
  }

  Future<void> _sendRecordedVoice() async {
    final replyTo = di<ToggleAppBarBloc>().state.replay?.messageId;
    final voice = await di<TextFieldBloc>().finishRecord();
    if (voice == null) return;
    _voice(voice.file, voice.seconds, replyTo);
  }

  /// The reply bar of this chat closes with its send; a send that finishes after the page closed leaves the next chat alone.
  void _sent() {
    if (mounted) di<ToggleAppBarBloc>().add(const InitAppBarEvent());
  }

  void _onRecordNotice(BuildContext context, RecordNotice? notice) =>
      showRecordNotice(context, notice);

  List<AppAttachItem> _attachItems() {
    final picker = _MediaPicker(widget.parameter);
    return [
      AppAttachItem(
        keyName: 'gallery',
        icon: Icons.photo_library_outlined,
        label: ChatStrings.attachFromGallery.tr(),
        onTap: () => picker.pickImage(camera: false),
      ),
      AppAttachItem(
        keyName: 'camera',
        icon: Icons.camera_alt_outlined,
        label: ChatStrings.attachTakePhoto.tr(),
        onTap: picker.pickImage,
      ),
      AppAttachItem(
        keyName: 'video',
        icon: Icons.videocam_outlined,
        label: ChatStrings.attachVideo.tr(),
        onTap: picker.pickVideo,
      ),
      if (Places.entries('gift.open').isNotEmpty)
        AppAttachItem(
          keyName: 'gift',
          icon: Icons.card_giftcard,
          label: Places.read<String Function()>('gift.open', 'label')?.call() ?? '',
          onTap: _openGift,
        ),
    ];
  }

  Future<void> _openGift() async {
    final peerId = int.tryParse(widget.parameter.userId) ?? 0;
    final roomId = widget.parameter.conversationId ?? (await di<RoomsDao>().findByPeerUserId(peerId))?.serverRoomId ?? 0;
    if (!mounted || peerId <= 0 || roomId <= 0) return;
    await Places.call('gift.open', {
      'context': context,
      'target': {'userId': '$peerId', 'userName': widget.parameter.name, 'userImage': widget.parameter.image},
      'transport': ChatGiftTransport(roomId: '$roomId', peerId: '$peerId').values,
    });
  }

  @override
  Widget build(BuildContext context) {
    return BlocListener<TextFieldBloc, TextFieldStates>(
      bloc: di<TextFieldBloc>(),
      listenWhen: (prev, curr) => prev.noticeSeq != curr.noticeSeq,
      listener: (context, state) => _onRecordNotice(context, state.notice),
      child: BlocBuilder<TextFieldBloc, TextFieldStates>(
        bloc: di<TextFieldBloc>(),
        buildWhen: (prev, curr) => prev.isRecording != curr.isRecording,
        builder: (context, rec) => AppComposerBar(
          controller: messageController,
          hint: ChatStrings.typeMessage.tr(),
          replyPreview: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              ChatLinkPreviewBar(draft: _linkDraft),
              _ReplayBoxBody(name: widget.parameter.name),
            ],
          ),
          fieldOverride: rec.isRecording ? const VoiceBoxBody() : null,
          maxLength: kMaxMessageLength,
          keyboardType: TextInputType.multiline,
          onChanged: (value) {
            if (value.isNotEmpty) _tellTyping();
          },
          onSend: _handleSendAction,
          onCamera: () => _MediaPicker(widget.parameter).pickImage(),
          attachItems: rec.isRecording ? null : _attachItems(),
          micBuilder: (_) => _MicHoldButton(onRelease: _sendRecordedVoice, onSend: _handleSendAction),
          attachLabel: ChatStrings.composerAttach.tr(),
          cameraLabel: ChatStrings.composerCamera.tr(),
          sendLabel: ChatStrings.composerSend.tr(),
          micLabel: ChatStrings.composerMic.tr(),
        ),
      ),
    );
  }

  void _message(String text, String? replyTo, LinkPreviewChoice link) {
    di<SendMessagesBloc>().add(
      SendMessagesEvent(
        userId: widget.parameter.userId,
        chatId: widget.parameter.conversationId,
        isNotFriend: widget.parameter.isNotFriend,
        messageId: replyTo,
        message: text,
        linkPreview: link.preview,
        noLinkPreview: link.declined,
      ),
    );
    _sent();
  }

  /// The voice goes to the outbox like a picked photo: with no network it waits there and is sent when the network is back.
  Future<void> _voice(File voiceFile, int seconds, String? replyTo) async {
    di<SendMessagesBloc>().add(
      SendMessagesEvent(
        userId: widget.parameter.userId,
        chatId: widget.parameter.conversationId,
        isNotFriend: widget.parameter.isNotFriend,
        xFile: voiceFile,
        duration: seconds.toString(),
        messageId: replyTo,
      ),
    );
    _sent();
  }
}

/// How far the finger went since the press (screen directions), shared by the mic button and the bar that replaces the text
/// field while holding. One recorder exists at a time (the TextFieldBloc is a singleton), so one notifier is enough.
final ValueNotifier<Offset> _recordDrag = ValueNotifier<Offset>(Offset.zero);

const double _recordCancelDistance = 90;
const double _recordLockDistance = 70;

/// The send of the conversation that owns the microphone now, for the send button of the locked panel.
Future<void> Function()? _recordSend;

/// What replaces the text field while recording: the slide bar while the finger is down, the kit locked panel once locked
/// (delete, pause or resume, send). The look is the kit's; this only feeds it from the recorder.
class VoiceBoxBody extends StatelessWidget {
  const VoiceBoxBody({super.key});

  @override
  Widget build(BuildContext context) {
    final bloc = di<TextFieldBloc>();
    return BlocBuilder<TextFieldBloc, TextFieldStates>(
      bloc: bloc,
      buildWhen: (p, c) => p.isLocked != c.isLocked || p.isPaused != c.isPaused || p.counter != c.counter || p.isRecording != c.isRecording,
      builder: (context, state) {
        if (!state.isRecording) return const SizedBox.shrink();
        final elapsed = Duration(seconds: state.counter);
        if (state.isLocked) {
          return ListenableBuilder(
            listenable: state.recordController,
            builder: (context, _) => AppRecordLockedPanel(
              elapsed: elapsed,
              amplitudes: [for (final v in state.recordController.waveData) (v * 2).toDouble()],
              paused: state.isPaused,
              onDelete: bloc.cancelRecord,
              onTogglePause: bloc.pauseOrResumeRecorder,
              onSend: () => _recordSend?.call(),
              deleteLabel: ChatStrings.deleteLabel.tr(),
              pauseLabel: ChatStrings.pauseAction.tr(),
              resumeLabel: ChatStrings.resumeAction.tr(),
              sendLabel: ChatStrings.composerSend.tr(),
            ),
          );
        }
        return ValueListenableBuilder<Offset>(
          valueListenable: _recordDrag,
          builder: (context, drag, _) => AppRecordSlideBar(
            elapsed: elapsed,
            slideLabel: ChatStrings.voiceSlideToCancel.tr(),
            cancelProgress: drag.dx.abs() / _recordCancelDistance,
          ),
        );
      },
    );
  }
}

/// The hold-to-record microphone, as in WhatsApp: hold records, lift sends, slide toward the start to cancel, slide up to lock
/// (then the panel takes over). A tap too short to record sends nothing and the bloc tells the user to hold. Going to the
/// background, a call or a cancelled touch never sends and never loses the recording: it locks and pauses it.
class _MicHoldButton extends StatefulWidget {
  const _MicHoldButton({required this.onRelease, required this.onSend});

  final Future<void> Function() onRelease;

  final Future<void> Function() onSend;

  @override
  State<_MicHoldButton> createState() => _MicHoldButtonState();
}

class _MicHoldButtonState extends State<_MicHoldButton> with WidgetsBindingObserver {
  Offset? _origin;
  bool _decided = false;
  String? _hint;
  Timer? _hintTimer;
  StreamSubscription<TextFieldStates>? _noticeSub;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    _recordSend = widget.onSend;
    final bloc = di<TextFieldBloc>();
    var seen = bloc.state.noticeSeq;
    _noticeSub = bloc.stream.listen((s) {
      if (s.noticeSeq == seen) return;
      seen = s.noticeSeq;
      final text = switch (s.notice) {
        RecordNotice.tooShort => ChatStrings.voiceHoldToRecord.tr(),
        RecordNotice.micEnabled => ChatStrings.micEnabledHoldAgain.tr(),
        _ => null,
      };
      if (text == null || !mounted) return;
      _hintTimer?.cancel();
      setState(() => _hint = text);
      _hintTimer = Timer(const Duration(seconds: 3), () {
        if (mounted) setState(() => _hint = null);
      });
    });
  }

  @override
  void didUpdateWidget(_MicHoldButton old) {
    super.didUpdateWidget(old);
    _recordSend = widget.onSend;
  }

  @override
  void dispose() {
    _hintTimer?.cancel();
    _noticeSub?.cancel();
    WidgetsBinding.instance.removeObserver(this);
    _recordDrag.value = Offset.zero;
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState lifecycle) {
    if (lifecycle == AppLifecycleState.resumed) return;
    _keepSafe();
  }

  /// Locks the recording and pauses it: it stays, nothing is sent, the user decides when back.
  void _keepSafe() {
    final bloc = di<TextFieldBloc>();
    if (!bloc.state.isRecording) return;
    _decided = true;
    _recordDrag.value = Offset.zero;
    bloc.lockRecord();
    if (!bloc.state.isPaused) bloc.pauseOrResumeRecorder();
  }

  void _down(PointerDownEvent e) {
    _origin = e.position;
    _decided = false;
    _recordDrag.value = Offset.zero;
    HapticFeedback.lightImpact();
    di<TextFieldBloc>().startRecord();
  }

  void _move(PointerMoveEvent e) {
    final origin = _origin;
    if (origin == null || _decided) return;
    final delta = e.position - origin;
    final towardCancel = (AppLanguage.isRtl ? delta.dx : -delta.dx).clamp(0.0, _recordCancelDistance);
    final up = (-delta.dy).clamp(0.0, _recordLockDistance);
    _recordDrag.value = Offset((AppLanguage.isRtl ? 1 : -1) * towardCancel, -up);
    if (towardCancel >= _recordCancelDistance) {
      _decided = true;
      _recordDrag.value = Offset.zero;
      HapticFeedback.lightImpact();
      di<TextFieldBloc>().cancelRecord();
    } else if (up >= _recordLockDistance) {
      _decided = true;
      _recordDrag.value = Offset.zero;
      HapticFeedback.lightImpact();
      di<TextFieldBloc>().lockRecord();
    }
  }

  void _up(PointerUpEvent e) {
    if (_origin == null) return;
    _origin = null;
    _recordDrag.value = Offset.zero;
    if (!_decided) widget.onRelease();
  }

  void _cancel(PointerCancelEvent e) {
    if (_origin == null) return;
    _origin = null;
    if (_decided) return;
    final bloc = di<TextFieldBloc>();
    if (bloc.state.isRecording) {
      _keepSafe();
    } else {
      bloc.cancelRecord();
    }
  }

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<TextFieldBloc, TextFieldStates>(
      bloc: di<TextFieldBloc>(),
      buildWhen: (prev, curr) => prev.isRecording != curr.isRecording || prev.isLocked != curr.isLocked,
      builder: (context, state) {
        if (state.isLocked) return const SizedBox.shrink();
        return Stack(
          clipBehavior: Clip.none,
          alignment: Alignment.center,
          children: [
            if (state.isRecording)
              Positioned(
                left: 0,
                right: 0,
                bottom: (AppSize.avatarSm + AppSpace.lg).h,
                height: (AppSize.avatarLg + AppSpace.xxxl).h,
                child: OverflowBox(
                  alignment: Alignment.bottomCenter,
                  minWidth: 0,
                  maxWidth: double.infinity,
                  minHeight: (AppSize.avatarLg + AppSpace.xxxl).h,
                  maxHeight: (AppSize.avatarLg + AppSpace.xxxl).h,
                  child: ValueListenableBuilder<Offset>(
                    valueListenable: _recordDrag,
                    builder: (context, drag, _) => AppRecordLockPill(progress: -drag.dy / _recordLockDistance),
                  ),
                ),
              ),
            if (_hint != null)
              Positioned(
                left: 0,
                right: 0,
                bottom: (AppSize.avatarSm + AppSpace.sm).h,
                height: AppSize.avatarLg.h,
                child: OverflowBox(
                  alignment: AlignmentDirectional.bottomEnd,
                  minWidth: 0,
                  maxWidth: 260.w,
                  minHeight: 0,
                  maxHeight: AppSize.avatarLg.h,
                  child: IgnorePointer(
                    child: Container(
                      key: const ValueKey('mic_hint'),
                      padding: context.paddingSymmetric(horizontal: AppSpace.md, vertical: AppSpace.sm),
                      decoration: BoxDecoration(
                        color: ColorManager.surfaceCardColor,
                        borderRadius: BorderRadius.circular(AppRadius.md.r),
                        boxShadow: [BoxShadow(color: AppRole.shadow(0.2), blurRadius: 6, offset: const Offset(0, 2))],
                      ),
                      child: Text(_hint!, style: Theme.of(context).textTheme.bodySmall),
                    ),
                  ),
                ),
              ),
            Listener(
              key: const ValueKey('composer_mic'),
              behavior: HitTestBehavior.opaque,
              onPointerDown: _down,
              onPointerMove: _move,
              onPointerUp: _up,
              onPointerCancel: _cancel,
              child: ValueListenableBuilder<Offset>(
                valueListenable: _recordDrag,
                builder: (context, drag, _) => AppRecordMicButton(
                  held: state.isRecording,
                  dragOffset: drag,
                  semanticLabel: ChatStrings.composerMic.tr(),
                ),
              ),
            ),
          ],
        );
      },
    );
  }
}

class _ReplayBoxBody extends StatelessWidget {
  const _ReplayBoxBody({required this.name});

  final String name;

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<ToggleAppBarBloc, ToggleAppBarState>(
      bloc: di<ToggleAppBarBloc>(),
      buildWhen: (p, c) =>
          p.isReplying != c.isReplying || p.replay != c.replay,
      builder: (context, state) {
        return AnimatedSize(
          duration: const Duration(milliseconds: 400),
          child: state.isReplying
              ? Container(
                  margin: context.paddingSymmetric(horizontal: 0),
              padding: context.paddingAll(7.5),
              color: ColorManager.surfaceCardColor,
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Container(
                    width: 4.w,
                    height: 40.h,
                    color: AppRole.accent,
                    margin: context.paddingAll(7.5),
                  ),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        TextWidget(
                          Methods.isMe('${state.replay?.senderId}')
                              ? ChatStrings.you.tr()
                              : name,
                          style: context.bodyMedium.w600
                              .colorExt(AppRole.accentText),
                        ),
                        5.hBox,
                        state.replay?.messageType == "img"
                            ? Row(
                                children: [
                                  Icon(
                                    Icons.photo_outlined,
                                    size: 14.h,
                                    color: AppRole.textSecondary,
                                  ),
                                  3.5.wBox,
                                  TextWidget(
                                    StringManager.photo.tr(),
                                    style: context.bodyMedium
                                        .size(15)
                                        .colorExt(ColorManager.secondaryText),
                                  ),
                                ],
                              )
                            : state.replay?.messageType == 'voice'
                                ? Row(
                                    children: [
                                      Icon(
                                        Icons.mic,
                                        size: 14.h,
                                        color: AppRole.textSecondary,
                                      ),
                                      3.5.wBox,
                                      TextWidget(
                                        MessagesStrings.voice.tr(),
                                        style: context.bodyMedium
                                            .size(15)
                                            .colorExt(
                                                ColorManager.secondaryText),
                                      ),
                                    ],
                                  )
                                : state.replay?.messageType == 'video'
                                    ? Row(
                                        children: [
                                          Icon(
                                            Icons.videocam,
                                            size: 14.h,
                                            color: AppRole.textSecondary,
                                          ),
                                          3.5.wBox,
                                          TextWidget(
                                            MessagesStrings.video.tr(),
                                            style: context.bodyMedium
                                                .size(15)
                                                .colorExt(
                                                    ColorManager.secondaryText),
                                          ),
                                        ],
                                      )
                                    : TextWidget(
                                        ShareWire.previewText(state.replay?.message) ??
                                            '${state.replay?.message}',
                                        style: context.bodyMedium.colorExt(
                                            ColorManager.secondaryText),
                                      ),
                      ],
                    ),
                  ),
                  IconButton(
                    icon: Icon(
                      Icons.close,
                      color: AppRole.textSecondary,
                    ),
                    onPressed: () => di<ToggleAppBarBloc>()
                      ..add(const ShowReplayBoxEvent(isReplying: false))
                      ..add(const InitAppBarEvent()),
                  ),
                ],
              ),
            )
              : const SizedBox.shrink(),
        );
      },
    );
  }
}

/// The send of every composer (private, group, channel): while a recording is open (the locked panel send, or the round
/// button) it finishes and sends the voice; otherwise it sends the typed text.
Future<void> chatSendAction({required Future<void> Function() sendVoice, required FutureOr<void> Function() sendText}) async {
  if (di<TextFieldBloc>().state.isRecording) {
    await sendVoice();
    return;
  }
  await sendText();
}

/// The hold-to-record microphone of the chat composer (press, hold, slide to cancel or up to lock) for
/// `AppComposerBar.micBuilder`, so the group and channel composers use the same gesture as the one-to-one chat.
Widget chatMicButton({required Future<void> Function() onRelease, required Future<void> Function() onSend}) =>
    _MicHoldButton(onRelease: onRelease, onSend: onSend);
