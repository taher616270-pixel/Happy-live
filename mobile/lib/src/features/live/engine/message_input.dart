import 'package:general/src/components/partial_ban/partial_ban.dart';
import 'package:general/src/features/live/live_strings.dart';
import 'package:general/src/components/user_tiers/user_tiers.dart';
import 'package:general/src/components/person_look/user_look.dart';
import 'package:general/src/features/live/live_colors.dart';
// Flutter imports:
import 'package:general/src/core/index.dart';
import 'package:general/src/components/utd_stream/user_in_room_model.dart';
import 'package:general/src/components/utd_stream/users_cache.dart';
import 'package:general/src/features/live/engine/users_directory.dart';
import 'package:general/src/features/live/engine/live_user_row.dart';
import 'package:general/src/features/live/api.dart';
import 'package:general/src/components/word_filter/word_filter.dart';

class InLiveMessageInput extends StatefulWidget {
  const InLiveMessageInput({
    super.key,
    this.placeHolder,
    this.payloadAttributes,
    this.backgroundColor,
    this.inputBackgroundColor,
    this.textColor,
    this.textHintColor,
    this.cursorColor,
    this.buttonColor,
    this.borderRadius,
    this.enabled = true,
    this.autofocus = true,
    this.onSubmit,
    this.valueNotifier,
    this.focusNotifier,
    this.mention,
    required this.roomIdResolver,
    required this.messageSender,
    required this.chatBanned,
    required this.participantIds,
  });

  final String? placeHolder;
  final String? mention;
  final Map<String, String>? payloadAttributes;
  final Color? backgroundColor;
  final Color? inputBackgroundColor;
  final Color? textColor;
  final Color? textHintColor;
  final Color? cursorColor;
  final Color? buttonColor;
  final double? borderRadius;
  final bool enabled;
  final bool autofocus;
  final VoidCallback? onSubmit;
  final ValueNotifier<String>? valueNotifier;
  final ValueNotifier<bool>? focusNotifier;

  /// Resolves the room id at send time. A callback, not a value, because the
  /// live room's `room` getter throws until the enter-room response lands.
  final String Function() roomIdResolver;

  /// Sends [message] with [userData] on this room's chat channel (the two kits
  /// expose distinct but structurally identical controllers, so the channel is
  /// injected rather than typed here).
  final void Function(String message, Map<String, dynamic> userData)
      messageSender;

  /// The kit controller's `chatBanned`: true while the room lists this user as
  /// banned from writing, or null when there is no controller yet. The composer
  /// locks the moment it turns true and reopens when it turns false.
  final ValueListenable<bool>? chatBanned;

  /// The ids of the people in the room now, for the @mention sheet.
  final Stream<List<int>> Function() participantIds;

  @override
  State<InLiveMessageInput> createState() => _InLiveMessageInputState();
}

class _InLiveMessageInputState extends State<InLiveMessageInput> {
  final TextEditingController textController = TextEditingController();
  ValueNotifier<bool> isEmptyNotifier = ValueNotifier(true);
  var focusNode = FocusNode();
  /// What an add-on put into the composer (a paid-message switch): null when
  /// nobody did.
  LiveComposerExtra? get _extra => liveComposerSlot.visible().firstOrNull?.builder;

  static final ValueNotifier<bool> _noActive = ValueNotifier<bool>(false);
  static final ValueNotifier<String> _noHint = ValueNotifier<String>('');

  /// The id of the room this input is bound to.
  String get _roomId => widget.roomIdResolver();

  void _sendOnChatChannel(String message, Map<String, dynamic> userData) =>
      widget.messageSender(message, userData);

  ValueListenable<bool>? _kitBanned;
  late final Listenable _lockSources;

  /// Locked by the room's chat-ban list (kit) or by a `write` restriction the
  /// server announced on the user channel.
  bool get _locked =>
      (_kitBanned?.value ?? false) || PartialBan.writeLocked.value;

  void _onLockChanged() {
    if (!mounted) return;
    if (_locked) focusNode.unfocus();
    setState(() {});
  }

  @override
  void initState() {
    super.initState();

    focusNode.addListener(onFocusChange);
    _kitBanned = widget.chatBanned;
    _lockSources = Listenable.merge([
      if (_kitBanned != null) _kitBanned!,
      PartialBan.writeLocked,
    ]);
    _lockSources.addListener(_onLockChanged);

    if (widget.mention != null) {
      textController.text = widget.mention!;
    }

    if (widget.valueNotifier != null) {
      textController.text = widget.valueNotifier!.value;

      isEmptyNotifier.value = textController.text.isEmpty;
    }
  }

  @override
  void dispose() {
    _lockSources.removeListener(_onLockChanged);
    super.dispose();
    _extra?.onClose?.call();

    focusNode
      ..removeListener(onFocusChange)
      ..dispose();
  }

  void onFocusChange() {
    widget.focusNotifier?.value = focusNode.hasFocus;
  }

  void _showMentionDialog() {
    showAppBottomSheet(
      context,
      bare: true,
      child: Container(
        clipBehavior: Clip.antiAlias,
        decoration: BoxDecoration(
          color: AppRole.surface,
          borderRadius: BorderRadius.vertical(top: Radius.circular(AppRadius.lg.r)),
        ),
        child: Builder(builder: (context) {
        return DraggableScrollableSheet(
          expand: false,
          initialChildSize: 0.3,
          minChildSize: 0.2,
          maxChildSize: 0.5,
          builder: (context, scrollController) {
            return StreamBuilder<List<int>>(
              stream: widget.participantIds(),
              builder: (context, snapshot) {
                final allUsers = (snapshot.data ?? const <int>[]).toSet();

                final mentionedNames = RegExp(r'@([\w_]+)')
                    .allMatches(textController.text)
                    .map((m) => m.group(1)?.toLowerCase())
                    .whereType<String>()
                    .toSet();

                final users = List.of(allUsers)
                  ..removeWhere((id) {
                    final user = UsersCache().getUser(id);
                    if (user == null) return false;
                    final name =
                        user.name?.replaceAll(' ', '_').toLowerCase() ?? '';
                    return name ==
                            MyDataModel.getInstance().name?.toLowerCase() ||
                        mentionedNames.contains(name);
                  });

                if (users.isEmpty) {
                  return const SizedBox();
                }

                final userWidgets = List.generate(users.length, (index) {
                  final userId = users[index];
                  final cachedUser = UsersCache().getUser(userId);

                  if (cachedUser != null) {
                    return _buildUserRow(
                      context,
                      scrollController,
                      cachedUser,
                      textController,
                    );
                  } else {
                    return FutureBuilder<Map<int, UserInRoomModel>>(
                      future: getUsersByIds([userId]),
                      builder: (context, snapshot) {
                        final fetchedUser =
                            snapshot.data?[userId] ?? const UserInRoomModel();
                        return _buildUserRow(
                          context,
                          scrollController,
                          fetchedUser,
                          textController,
                        );
                      },
                    );
                  }
                });

                return ListView.separated(
                  controller: scrollController,
                  padding: EdgeInsets.zero,
                  itemCount: userWidgets.length,
                  separatorBuilder: (_, __) => Container(
                    height: 1.h,
                    color: AppRole.textSecondary.withValues(alpha: 0.1),
                  ),
                  itemBuilder: (_, index) => userWidgets[index],
                );
              },
            );
          },
        );
        }),
      ),
    );
  }

  Widget _buildUserRow(
    BuildContext context,
    ScrollController scrollController,
    UserInRoomModel user,
    TextEditingController textController,
  ) {
    return GestureDetector(
      onTap: () {
        final text = textController.text;
        final newText = text.replaceRange(
          text.lastIndexOf('@'),
          text.length,
          "@${(user.name ?? '').replaceAll(' ', '_')} ",
        );
        textController.text = newText;
        textController.selection = TextSelection.fromPosition(
          TextPosition(offset: textController.text.length),
        );
        Navigator.pop(context);
      },
      child: LiveUserRow(
        canClick: false,
        frame: user.frame ?? '',
        frameType: user.frameType ?? '',
        vip: user.vipImage ?? '',
        image: user.image ?? '',
        name: user.name ?? '',
        id: user.id.toString(),
        gender: user.gender ?? 1,
        senderImage: user.senderLevelImage ?? '',
        receiverImage: user.receiverLevelImage ?? '',
        age: user.age ?? 0,
        uid: user.uid ?? '',
        coloredName:
            Methods.safeHexColor(user.vipColorName) ?? AppRole.textPrimary,
        imageColorEntity: user.imageColorEntity,
        specialId: user.specialId,
        idImage: user.idImage ?? '',
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<bool>(
      valueListenable: _extra?.active ?? _noActive,
      builder: (context, bool value, Widget? child) => Container(
        padding: EdgeInsets.symmetric(horizontal: AppSpace.md.w, vertical: AppSpace.md.h),
        color: widget.backgroundColor ??
            LiveColors.composerBackground.withValues(alpha: (0.8)),
        child: ConstrainedBox(
          constraints: BoxConstraints(
            minHeight: 50.h,
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              if (_extra != null) ...[
                _extra!.switchBuilder(context),
                AppSpace.md.hBox,
              ],
              if (_locked) ...[
                Padding(
                  padding: EdgeInsets.symmetric(horizontal: AppSpace.md.w),
                  child: Row(
                    children: [
                      Icon(Icons.block, color: AppRole.danger, size: 18.sp),
                      AppSpace.sm.wBox,
                      Expanded(
                        child: Text(
                          LiveStrings.bannedFromWriting.tr(),
                          key: const ValueKey('chat_banned_notice'),
                          style: AppText.body(context, color: AppRole.danger),
                        ),
                      ),
                    ],
                  ),
                ),
                AppSpace.sm.hBox,
              ],
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  AppSpace.md.wBox,
                  ValueListenableBuilder<String>(
                    valueListenable: _extra?.hint ?? _noHint,
                    builder: (context, String value, Widget? child) =>
                        messageInput(numPobUp: value),
                  ),
                  AppSpace.md.wBox,
                  sendButton(),
                  AppSpace.md.wBox,
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget messageInput({required String numPobUp}) {
    final messageSendCursorColor =
        widget.cursorColor ?? LiveColors.composerCursor;
    final messageSendHintStyle = AppText.body(context, color: widget.textHintColor ?? LiveColors.composerHint);

    final ValueNotifier<int> charCount = ValueNotifier<int>(0);

    return ValueListenableBuilder<int>(
      valueListenable: charCount,
      builder: (context, count, _) => Expanded(
        child: Container(
          constraints: BoxConstraints(
            minHeight: 78.h,
            maxHeight: 180.h,
          ),
          decoration: BoxDecoration(
            color: AppRole.surface,
            borderRadius: BorderRadius.circular(AppRadius.lg.r),
          ),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Flexible(
                child: AppTextField.styled(
                _locked
                    ? LiveStrings.bannedFromWriting.tr()
                    : (_extra?.active.value ?? false)
                    ? numPobUp
                    : (widget.placeHolder ?? LiveStrings.sayHere.tr()),
                readOnly: !(widget.enabled && !_locked),
                isTappedOutside: false,
                keyboardType: TextInputType.multiline,
                minLines: 1,
                maxLines: 6,
                autofocus: widget.autofocus,
                focusNode: focusNode,
                inputFormatters: [
                  LengthLimitingTextInputFormatter(199),
                ],
                controller: textController,
                onChanged: (String? typed) {
                  final inputMessage = typed ?? '';
                  if (inputMessage.endsWith('@')) {
                    _showMentionDialog();
                  }
                  widget.valueNotifier?.value = inputMessage;

                  final valueIsEmpty = inputMessage.isEmpty;
                  if (valueIsEmpty != isEmptyNotifier.value) {
                    isEmptyNotifier.value = valueIsEmpty;
                  }

                  charCount.value = inputMessage.length;
                },
                // DRIFT FIX: the keyboard action key inserts a NEW LINE and
                // sending is only via the send button (owner spec). The spec had
                    // landed in the live room, group chat and direct messages, but the
                    // audio room was missed and stayed on TextInputAction.send — which
                    // on this multiline field (minLines 1 / maxLines null) left the
                    // user unable to enter a line break at all.
                textInputAction: TextInputAction.newline,
                cursorColor: messageSendCursorColor,
                textColor: widget.textColor ?? AppRole.textPrimary,
                textSize: 15,
                hintStyle: messageSendHintStyle,
                contentPadding: EdgeInsets.only(left: AppSpace.md.w, right: AppSpace.md.w, bottom: AppSpace.xs.h),
                border: InputBorder.none,
                fillColor: AppRole.surface,
              ),
              ),
              Padding(
                padding: EdgeInsetsDirectional.only(end: AppSpace.md.w),
                child: Align(
                  alignment: AlignmentDirectional.centerEnd,
                  child: Text(
                    '$count / 100',
                    style: AppText.caption(context, color: LiveColors.composerCounter),
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget sendButton() {
    return ValueListenableBuilder<bool>(
      valueListenable: isEmptyNotifier,
      builder: (context, bool isEmpty, Widget? child) {
        return GestureDetector(
          onTap: () {
            if (!isEmpty && !_locked) send();
          },
          child: Container(
            decoration: BoxDecoration(
              color: widget.buttonColor,
              shape: BoxShape.circle,
            ),
            child: Padding(
              padding: const EdgeInsets.all(AppSpace.md),
              child: Icon(
                Icons.send,
                color: AppRole.onAccent,
                size: 25.sp,
              ),
            ),
          ),
        );
      },
    );
  }

  void send() {
    if (_locked) return;
    String message = textController.text.trim();
    if (message.isNotEmpty) {
      if (!WordFilter.allows(message)) return;
      if (_extra?.active.value ?? false) {
        _extra!.onSend(_roomId, message);
      }
      _sendOnChatChannel(
        message,
        {
          "img": MyDataModel.getInstance().profile?.image ?? "",
          "bu": MyDataModel.getInstance().extras.text('bubble') ?? "",
          "buId": MyDataModel.getInstance().extras.integer('bubble_id').toString(),
          "sender_level_img": UserTiers.of(MyDataModel.getInstance().extras).senderPlate ?? "",
          "receiver_level_img": UserTiers.of(MyDataModel.getInstance().extras).receiverPlate ?? "",
          "plate": UserLook.of(MyDataModel.getInstance().extras).emblem,
          "name_color": UserLook.of(MyDataModel.getInstance().extras).nameColor,
          "senderId": MyDataModel.getInstance().id?.toString() ?? "",
          "senderName": MyDataModel.getInstance().name ?? "",
          'type': 'message',
        },
      );
      textController.clear();

      widget.valueNotifier?.value = '';

      widget.onSubmit?.call();
    }
  }

}
