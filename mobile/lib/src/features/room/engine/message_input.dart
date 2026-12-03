import 'package:general/src/components/partial_ban/partial_ban.dart';
import 'package:general/src/components/user_tiers/user_tiers.dart';
import 'package:general/src/features/room/room_strings.dart';
// Flutter imports:
import 'package:general/src/core/index.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/components/spend_price/price_parse.dart';
import 'package:general/src/components/utd_stream/user_in_room_model.dart';
import 'package:general/src/components/utd_stream/users_cache.dart';
import 'package:general/src/features/room/engine/users_directory.dart';
import 'package:general/src/features/room/room_scene.dart';
import 'package:general/src/features/room/room_user_row.dart';
import 'package:general/src/components/utd_stream/special_message.dart';
import 'package:general/src/core/base/typed_text_check.dart';
import 'package:general/src/features/room/room_sender_look.dart';

class InRoomMessageInput extends StatefulWidget {
  const InRoomMessageInput({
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

  /// The special message price per message, as last read from
  /// `special_message_coin`. A refused send is judged against it.
  static int? get specialMessagePrice => parsePrice(
      _InRoomMessageInputState.specialMessagePriceText.value);

  /// The confirm shown when the special message is switched on, priced from the
  /// last `special_message_coin` read. An unread price stays unknown ("—").
  static Future<Map<String, Object?>?> confirmSpecialMessage(BuildContext context) {
    final price = specialMessagePrice;
    return Places.call('wallet.confirm_spend', {'context': context, 'title': RoomStrings.specialMessage.tr(), 'price': price, 'note': price == null
          ? null
          : RoomStrings.spendEachMessageCosts
              .tr(namedArgs: {'amount': '$price'}), 'fixedPalette': true});
  }

  @override
  State<InRoomMessageInput> createState() => _InRoomMessageInputState();
}

class _InRoomMessageInputState extends State<InRoomMessageInput> {
  final TextEditingController textController = TextEditingController();
  ValueNotifier<bool> isEmptyNotifier = ValueNotifier(true);
  var focusNode = FocusNode();
  /// `special_message_coin` as the server sent it. Empty means "not read" (the
  /// read failed, or the client has no row - and the server then charges its
  /// own default of 50): unknown, never "0", which would read as Free.
  static ValueNotifier<String> specialMessagePriceText =
      ValueNotifier<String>('');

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
    SpecialMessages.current.disable();

    focusNode
      ..removeListener(onFocusChange)
      ..dispose();
  }

  void onFocusChange() {
    widget.focusNotifier?.value = focusNode.hasFocus;
  }

  void _showMentionDialog() {
    showAppBottomSheet(context, bare: true, child: Container(decoration: BoxDecoration(color: ColorManager.white, borderRadius: BorderRadius.vertical(top: Radius.circular(AppRadius.sheet.r))), child: Builder(builder: (BuildContext context) {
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
                    color: ColorManager.grey.withValues(alpha: 0.1),
                  ),
                  itemBuilder: (_, index) => userWidgets[index],
                );
              },
            );
          },
        );
      })));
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
      child: RoomUserRows.build(
        context,
        RoomSceneContext(
          roomId: _roomId,
          ownerId: '',
          isHost: false,
          extras: {roomUserRowUserExtra: user},
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<bool>(
      valueListenable: SpecialMessages.current.isEnabled,
      builder: (context, bool value, Widget? child) => Container(
        padding: EdgeInsets.symmetric(horizontal: AppSpace.sm.w, vertical: AppSpace.sm.h),
        color: widget.backgroundColor ??
            ColorManager.lightBlack.withValues(alpha: (0.8)),
        child: ConstrainedBox(
          constraints: BoxConstraints(
            minHeight: 50.h,
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              if (SpecialMessages.available) ...[
              InkWell(
                onTap: () async {
                  final banner = SpecialMessages.current;
                  // Switching it off spends nothing.
                  if (banner.isEnabled.value) {
                    banner.disable();
                    return;
                  }
                  await getUserPopUp();
                  if (!mounted) return;

                  // Every message sent with the special message on is charged
                  // special_message_coin, so switching it on is the spend the user
                  // confirms - with the per-message price and the live balance.
                  final approval =
                      await InRoomMessageInput.confirmSpecialMessage(context);
                  if (approval?['approved'] != true || !mounted) return;
                  banner.enable();
                },
                child: Container(
                  padding: EdgeInsetsDirectional.symmetric(
                    vertical: 5.h,
                    horizontal: 10.w,
                  ),
                  decoration: BoxDecoration(
                    color: value
                        ? ColorManager.yellow
                        : ColorManager.grey.withValues(alpha: 0.5),
                    borderRadius: BorderRadius.circular(AppRadius.sm.r),
                  ),
                  child: Text(
                    RoomStrings.specialMessage.tr(),
                    style: context.bodyMedium.colorExt(PinnedColors.textPrimary),
                  ),
                ),
              ),
              SizedBox(height: AppSpace.sm.h),
              ],
              if (_locked) ...[
                Padding(
                  padding: EdgeInsets.symmetric(horizontal: AppSpace.sm.w),
                  child: Row(
                    children: [
                      Icon(Icons.block, color: ColorManager.red, size: 18.sp),
                      SizedBox(width: AppSpace.xs.w),
                      Expanded(
                        child: Text(
                          RoomStrings.bannedFromWriting.tr(),
                          key: const ValueKey('chat_banned_notice'),
                          style: TextStyle(
                            color: ColorManager.red,
                            fontSize: AppText.preview(context).fontSize!,
                            fontWeight: FontWeight.w600,
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
                SizedBox(height: AppSpace.sm.h),
              ],
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  SizedBox(width: AppSpace.sm.w),
                  ValueListenableBuilder<String>(
                    valueListenable: specialMessagePriceText,
                    builder: (context, String value, Widget? child) =>
                        messageInput(numPobUp: value),
                  ),
                  SizedBox(width: AppSpace.sm.w),
                  sendButton(),
                  SizedBox(width: AppSpace.sm.w),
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
        widget.cursorColor ?? ColorManager.hanPurple;
    final messageSendHintStyle = TextStyle(
      color: widget.textHintColor ?? ColorManager.grayMouce4,
      fontSize: AppText.title(context).fontSize!,
      fontWeight: FontWeight.w400,
    );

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
            color: ColorManager.white,
            borderRadius: BorderRadius.circular(AppRadius.lg.r),
          ),
          child: AppTextField.styled(
            _locked
                ? RoomStrings.bannedFromWriting.tr()
                : SpecialMessages.current.isEnabled.value
                ? RoomStrings.youWillSpendAmount.tr(namedArgs: {'amount': numPobUp.isEmpty ? '—' : numPobUp})
                : widget.placeHolder ?? RoomStrings.saySomething.tr(),
            readOnly: !(widget.enabled && !_locked),
            keyboardType: TextInputType.multiline,
            minLines: 1,
            maxLines: 6,
            maxLength: 199,
            showMaxLength: true,
            autofocus: widget.autofocus,
            focusNode: focusNode,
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
            // sending is only via the send button (owner spec).
            textInputAction: TextInputAction.newline,
            cursorColor: messageSendCursorColor,
            textColor: widget.textColor ?? ColorManager.white,
            textSize: 16.sp,
            hintStyle: messageSendHintStyle,
            contentPadding: EdgeInsets.only(
              left: AppSpace.sm.w,
              right: AppSpace.sm.w,
              bottom: AppSpace.xs.h,
            ),
            border: InputBorder.none,
            fillColor: ColorManager.white,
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
              padding: const EdgeInsets.all(AppSpace.sm),
              child: Icon(
                Icons.send,
                color: ColorManager.white,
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
      if (!TypedTextCheck.allows(message, field: 'message')) return;
      if (SpecialMessages.current.isEnabled.value) {
        SpecialMessages.current.send(
          roomId: _roomId,
          message: textController.text.trim(),
        );
      }
      _sendOnChatChannel(
        message,
        {
          "img": MyDataModel.getInstance().profile?.image ?? "",
          "bu": MyDataModel.getInstance().extras.text('bubble') ?? "",
          "buId": MyDataModel.getInstance().extras.integer('bubble_id').toString(),
          "sender_level_img": UserTiers.of(MyDataModel.getInstance().extras).senderPlate ?? "",
          "receiver_level_img": UserTiers.of(MyDataModel.getInstance().extras).receiverPlate ?? "",
          "plate": RoomSenderLook.of(MyDataModel.getInstance().extras).emblem,
          "name_color": RoomSenderLook.of(MyDataModel.getInstance().extras).nameColor,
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

  Future<void> getUserPopUp() async {
    specialMessagePriceText.value = await SpecialMessages.current.fetchPrice();
  }
}
