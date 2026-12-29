import 'package:general/src/features/room/presentation/component/messages/room_chat_line_place.dart';
import 'package:general/src/features/room/engine/agora_room_controller.dart';
import 'package:general/src/features/room/room_strings.dart';
import 'package:general/src/features/room/presentation/component/messages/messages_button/audio_input_board.dart';
import 'package:general/src/features/room/room_scene.dart';
import 'package:general/src/components/utd_stream/message_skin.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/room_stage_looks.dart';
import 'package:general/src/components/utd_stream/join_timeline.dart';
import 'package:general/src/features/room/engine/chat_sender.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/room/room.dart';
import 'package:general/src/features/room/engine/room_message_processor.dart';

class MessagesView extends StatefulWidget {
  final UTDChatMessage? message;

  const MessagesView({
    super.key,
    required this.message,
  });

  @override
  State<MessagesView> createState() => _MessagesViewState();
}

class _MessagesViewState extends State<MessagesView> {
  /// DRIFT FIX: the bad-words-filtered / translated message text, computed once
  /// per message (a chat line's text never changes after arrival) instead of on
  /// every rebuild. [formatMessage] loops every compiled bad-word regex via
  /// replaceAll, the dominant per-row build cost when a new message rebuilds
  /// the visible list — and the tabbed list rebuilds on a 100ms tick. This
  /// caching existed only in the live room's LiveMessagesView; the audio room,
  /// the far busier screen, kept recomputing on every build.
  String _formattedText = '';

  @override
  void initState() {
    super.initState();
    _formattedText = formatMessage(widget.message).sanitizedForDisplay;
    if (!RoomMessageProcessor.isSystemLine(widget.message)) JoinTimeline.commentShown();
    // Temporary trace (?diag=9): a row was built for this line.
    AgoraRoomController.instance
        .traceClient('row:${widget.message?.text.length ?? 0}');
  }

  @override
  void didUpdateWidget(covariant MessagesView oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.message?.messageID != widget.message?.messageID ||
        oldWidget.message?.text != widget.message?.text) {
      _formattedText = formatMessage(widget.message).sanitizedForDisplay;
    }
  }

  /// Name shown for the sender: from the transport-proven identity when the id
  /// he wrote is not that identity (see [ChatSender]).
  String get _senderName {
    final m = widget.message;
    if (m == null) return '';
    return ChatSender.nameOf(
      senderUserId: m.senderUserId,
      senderIdentity: m.senderIdentity,
      senderName: m.senderName,
    );
  }

  @override
  Widget build(BuildContext context) {
    // Temporary trace (?diag=9): where this row actually landed.
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      final box = context.findRenderObject();
      if (box is RenderBox && box.hasSize) {
        final pos = box.localToGlobal(Offset.zero);
        AgoraRoomController.instance.traceClient(
            'rowbox:${box.size.width.round()}x${box.size.height.round()}@${pos.dx.round()},${pos.dy.round()}');
      } else {
        AgoraRoomController.instance.traceClient('rowbox:none');
      }
    });
    final attrs = widget.message?.userData ?? {};
    AgoraRoomController.instance.traceClient(
        'branch:sys=${RoomMessageProcessor.isSystemLine(widget.message)}:bu=${(attrs['bu']?.toString() ?? '').length}:fmt=${_formattedText.length}:name=${_senderName.length}:feat=${_featureLine(context, AppText.minSize.sp) != null}');
    return _buildCommentBody(
      context,
      attrs,
      Methods.safeHexColor(attrs["name_color"]?.toString() ?? "") ?? ColorManager.white,
      fontSize: AppText.minSize.sp,
    );
  }

  String formatMessage(UTDChatMessage? message) {
    final rawMessage = message?.text;
    if (rawMessage == null || rawMessage.isEmpty) return '';

    if (rawMessage.contains('BeAdMiN')) {
      return rawMessage.replaceAll(
          'BeAdMiN', ' ${RoomStrings.setAsAdministrator.tr()} ');
    }
    if (rawMessage.contains('removedFromAdmins')) {
      return rawMessage.replaceAll(
          'removedFromAdmins', ' ${RoomStrings.removedAsAdministrator.tr()} ');
    }

    // A gift announcement reads in the reader's language: whoever fills `gift.chat_line` knows the wire.
    final giftLine = Places.entry('gift.chat_line', 'gift')
        ?.get<String? Function(String)>('localize')
        ?.call(rawMessage);
    if (giftLine != null) return giftLine;
    return rawMessage;
  }

  int estimateLineCountByFixedCharLine(String text) {
    const int charsPerLine = 20;
    final int totalChars = text.length;
    final int lines = (totalChars / charsPerLine).ceil();

    if (totalChars % charsPerLine == 0 && totalChars != 0) {
      return lines + 1;
    }
    if (lines <= 1) return 1;

    return lines;
  }

  /// The line a feature draws for this message type (a lucky-gift win, a lucky
  /// box sent or won), or null for an ordinary comment. The data is the message
  /// attributes (a win carries its coins there) plus the sender's display name.
  Widget? _featureLine(BuildContext context, double fontSize) {
    final message = widget.message;
    if (message == null) return null;
    return anyChatLineFor(
      context,
      RoomMessage(type: message.text, data: {
        ...message.attributes,
        'senderName': _senderName,
        // the identity the transport proved for the line's publisher, put after the attributes so a line cannot name another: the lucky gifts
        // show a win line only for the person who won it
        'provenSenderId': message.senderIdentity ?? '',
      }),
      fontSize,
    );
  }

  /// The comment line, at most as wide as the comments look allows (a bubble of 75% of the screen for Asri) and with the sender's name in the look's ink; as the room always drew it when no look is chosen.
  Widget _buildCommentBody(
    BuildContext context,
    Map<String, dynamic> value,
    Color getNameColor, {
    required double fontSize,
  }) {
    final style = roomCommentsStyle;
    final plain = _commentBody(context, value, style?.nameInk?.call() ?? getNameColor, fontSize: fontSize);
    final body = style == null ? plain : roomInkHalo(style.inkHalo, plain);
    final factor = style?.maxWidthFactor;
    if (factor == null) return body;
    return Align(
      alignment: AlignmentDirectional.centerStart,
      child: ConstrainedBox(key: const ValueKey('room_comment_bubble'), constraints: BoxConstraints(maxWidth: MediaQuery.sizeOf(context).width * factor), child: body),
    );
  }

  Padding _commentBody(
    BuildContext context,
    Map<String, dynamic> value,
    Color getNameColor, {
    required double fontSize,
  }) {
    return Padding(
      padding: context.paddingAll(5),
      child: RoomMessageProcessor.isSystemLine(widget.message)
          ? Container(
              padding: context.paddingAll(5),
              decoration: roomCommentLineDecoration(fill: ColorManager.gray.withValues(alpha: (0.25)), radius: 4.radius),
              child: Text(
                _formattedText,
                style: context.bodyMedium
                    .size(fontSize)
                    .colorExt(roomCommentsStyle?.systemInk() ?? PinnedColors.gold),
              ),
            )
          : widget.message?.text.contains("joinRoom") ?? false
          ? Container(
              padding: context.paddingAll(5),
              decoration: roomCommentLineDecoration(fill: ColorManager.gray.withValues(alpha: (0.25)), radius: 4.radius),
              child: Text.rich(
                _textStyle(
                  entranceEnteredLine(_senderName.sanitizedForDisplay),
                  mentionStyle: context.bodyMedium
                      .size(fontSize)
                      .colorExt(PinnedColors.gold),
                  defaultStyle: context.bodyMedium
                      .size(fontSize)
                      .colorExt(ColorManager.white),
                ),
              ),
            )
          : (_featureLine(context, fontSize) ??
                  Row(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          mainAxisAlignment: MainAxisAlignment.start,
                          children: [
                            GestureDetector(
                              onLongPress: () {
                                String name = _senderName
                                    .replaceAll(" ", "_");
                                Navigator.of(context).push(
                                  AudioInRoomMessageInputBoard(
                                    mention: "@$name",
                                  ),
                                );
                              },
                              child: CacheImageWidget(
                                url: value['img']?.toString() ?? "",
                                height: 30.h,
                                width: 30.w,
                                shape: BoxShape.circle,
                                // Avatar context: a missing/failed sender image
                                // falls back to their initials, never the logo.
                                displayName: _senderName,
                              ),
                            ),
                            AppSpace.sm.wBox,
                            Expanded(
                              child: Column(
                                mainAxisAlignment: MainAxisAlignment.start,
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Column(
                                    mainAxisAlignment: MainAxisAlignment.start,
                                    crossAxisAlignment:
                                        CrossAxisAlignment.start,
                                    children: [
                                      GradientNameText(
                                        width: 110.w,
                                        // Chat rows: finite shimmer (3 sweeps)
                                        // then static — dozens of rows each
                                        // shimmering forever burn battery.
                                        shimmerLoop: 3,
                                        shimmer: widget.message?.userData["name_color"] !=
                                                null &&
                                            (widget.message?.userData["name_color"]
                                                        ?.toString() ??
                                                    '')
                                                .startsWith('#'),
                                        text: _senderName
                                            .sanitizedForDisplay,
                                        color: getNameColor,
                                        mainAxisAlignment:
                                            MainAxisAlignment.start,
                                        textAlign: TextAlign.center,
                                        textStyle: context.bodyMedium.w500
                                            .size(fontSize + 1)
                                            .colorExt(getNameColor),
                                      ),
                                      AppSpace.xs.hBox,
                                      // the VIP mark and the level pictures of the sender in the identity row: each in its own shape, never stretched
                                      IdentityRow(
                                        subject: _identityOf(value),
                                        showId: false,
                                        showTail: false,
                                        dense: true,
                                        copyable: false,
                                        alignment: WrapAlignment.start,
                                      ),
                                    ],
                                  ),
                                  AppSpace.xs.hBox,
                                  value["bu"] == null || value["bu"] == ""
                                      ? Container(
                                          decoration: roomCommentLineDecoration(fill: ColorManager.gray.withValues(alpha: (0.25)), radius: 3.radius),
                                          child: Padding(
                                            padding: context.paddingAll(5),
                                            child: Column(
                                              mainAxisAlignment:
                                                  MainAxisAlignment.start,
                                              crossAxisAlignment:
                                                  CrossAxisAlignment.start,
                                              children: [
                                                _buildMessageBody(
                                                  context,
                                                  fontSize,
                                                ),
                                              ],
                                            ),
                                          ),
                                        )
                                      : wrapMessageSkin(
                                          context,
                                          art: value["bu"] ?? "",
                                          child: _buildMessageBody(
                                            context,
                                            fontSize,
                                          ),
                                        ),
                                ],
                              ),
                            ),
                          ],
                        )),
    );
  }

  /// Who the identity row of a comment is drawn for: the sender. The VIP mark and the level pictures are what the features that own them read for
  /// him (one batched read for the comments on screen), not what the comment carries.
  IdentitySubject _identityOf(Map<String, dynamic> value) => IdentitySubject(
        userId: widget.message?.userData['id']?.toString(),
        flagHidden: true,
      );

  Widget _buildMessageBody(
    BuildContext context,
    double fontSize,
  ) {
    final gameType = widget.message?.attributes['gameType']?.toString();
    final gameLine = (gameType == null || gameType.isEmpty)
        ? null
        : anyChatLineFor(
            context,
            RoomMessage(
              type: 'game.$gameType',
              data: {
                ...?widget.message?.attributes,
                'text': widget.message?.text ?? '',
                'messageID': widget.message?.messageID ?? '',
              },
            ),
            fontSize,
          );
    if (gameLine != null) {
      return gameLine;
    } else {
      return Padding(
        padding: context.paddingSymmetric(horizontal: 8.0),
        child: Text.rich(
          _textStyle(
            _formattedText,
            mentionStyle: context.bodyMedium
                .size(fontSize)
                .colorExt(PinnedColors.gold),
            defaultStyle:
                context.bodyMedium.size(fontSize).colorExt(ColorManager.white),
          ),
        ),
      );
    }
  }

  /// DRIFT FIX: hoisted to a static — this was rebuilt on every _textStyle
  /// call (i.e. every chat row, every rebuild). The live room's
  /// LiveMessagesView already hoisted it; the audio room did not.
  static final RegExp _mentionRegex = RegExp(r'@\w+');

  TextSpan _textStyle(
    String text, {
    required TextStyle mentionStyle,
    required TextStyle defaultStyle,
  }) {
    final spans = <TextSpan>[];

    text.splitMapJoin(
      _mentionRegex,
      onMatch: (match) {
        spans.add(TextSpan(
          text: match[0],
          style: mentionStyle,
        ));
        return '';
      },
      onNonMatch: (nonMatch) {
        spans.add(
          TextSpan(
            text: nonMatch,
            style: defaultStyle,
          ),
        );
        return '';
      },
    );

    return TextSpan(children: spans);
  }
}
