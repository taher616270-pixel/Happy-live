import 'package:general/src/features/live/live_strings.dart';
import 'package:general/src/features/live/presentation/component/messages/live_game_lines.dart';
import 'package:general/src/features/live/engine/show_entro_widget.dart';
import 'package:general/src/components/utd_stream/message_skin.dart';
import 'package:general/src/components/utd_stream/system_lines.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/live/engine/chat_sender.dart';
import 'package:general/src/features/live/presentation/component/messages/messages_button/live_input_board.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/live/engine/live_scene.dart';
import 'package:utd_live_room_kit/utd_live_room_kit.dart' as live;

/// The live room's single-message renderer — a fork of the audio room's
/// `MessagesView`, typed against the LIVE kit's [live.UTDChatMessage] (the two
/// kits expose structurally identical but distinct chat types). Rendering is
/// identical; only the message type and the long-press mention input board
/// (which sends through the live chat channel) differ. The lucky-box / lucky-gift
/// views and inline game bodies are reused as-is — they take maps/strings, not
/// the kit type.
class LiveMessagesView extends StatefulWidget {
  final live.UTDChatMessage? message;

  /// Multiplies the message font size — the tabbed list's enlarge mode uses it
  /// so a host far from the phone can still read the chat.
  final double fontScale;

  const LiveMessagesView({
    super.key,
    required this.message,
    this.fontScale = 1.0,
  });

  @override
  State<LiveMessagesView> createState() => _LiveMessagesViewState();
}

class _LiveMessagesViewState extends State<LiveMessagesView> {
  /// The bad-words–filtered / translated message text, computed once per message
  /// (a chat line's text never changes after arrival) instead of on every
  /// rebuild. [formatMessage] loops every compiled bad-word regex via replaceAll,
  /// the dominant per-row build cost when a new message rebuilds the visible list.
  String _formattedText = '';

  @override
  void initState() {
    super.initState();
    _formattedText = formatMessage(widget.message);
  }

  @override
  void didUpdateWidget(covariant LiveMessagesView oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.message?.messageID != widget.message?.messageID ||
        oldWidget.message?.text != widget.message?.text) {
      _formattedText = formatMessage(widget.message);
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

  /// Who the identity row of a comment is drawn for: the sender (the transport-proven id). The VIP picture and the level pictures come from the
  /// batched read of the rows on screen, by that id, not from what the comment carries.
  IdentitySubject _identityOf() => IdentitySubject(
        userId: widget.message?.senderIdentity,
        flagHidden: true,
      );

  @override
  Widget build(BuildContext context) {
    final attrs = widget.message?.userData ?? {};
    final message = widget.message;
    if (message != null && liveGameTypeOf(message) != null) {
      final size =
          13 * widget.fontScale;
      return liveGameLine(context, message, size) ?? const SizedBox.shrink();
    }
    return _buildCommentBody(
      context,
      attrs,
      Methods.safeHexColor(attrs["name_color"]?.toString() ?? "") ?? AppRole.onDark,
      fontSize:
          13 * widget.fontScale,
    );
  }

  String formatMessage(live.UTDChatMessage? message) {
    final rawMessage = message?.text;
    if (rawMessage == null || rawMessage.isEmpty) return '';

    if (rawMessage.contains('BeAdMiN')) {
      return rawMessage.replaceAll(
          'BeAdMiN', ' ${LiveStrings.setAsAdministrator.tr()} ');
    }
    if (rawMessage.contains('removedFromAdmins')) {
      return rawMessage.replaceAll(
          'removedFromAdmins', ' ${LiveStrings.removedAsAdministrator.tr()} ');
    }

    // First tap-heart of a viewer's session (owner spec 2026-06-12): one
    // chat line "«فلان» أحب هذا البث ❤️" — sent ONCE by LiveTapsController;
    // every later tap is hearts only.
    if (rawMessage.contains('likedLive')) {
      return rawMessage.replaceAll(
          'likedLive', ' ${LiveStrings.chatLikedLive.tr()}');
    }
    // A viewer shared the broadcast (owner spec 2026-06-12): distinctive
    // line with the share emoji so it reads as a share, not a plain comment.
    if (rawMessage.contains('sharedLive')) {
      return rawMessage.replaceAll(
          'sharedLive', ' ${LiveStrings.chatSharedLive.tr()}');
    }
    // A viewer followed the host from inside the live (owner spec 2026-06-12):
    // ONE line per session, sent by LiveRoomData.noteHostFollowed from every
    // in-live follow entry point (card pill / details sheet / room profile).
    if (rawMessage.contains('followedLive')) {
      return rawMessage.replaceAll(
          'followedLive', ' ${LiveStrings.chatFollowedLive.tr()}');
    }
    // Host away/back system lines (sentinels broadcast by the host's
    // lifecycle observer — see LiveRoomScreen): viewers must know the host
    // stepped out briefly and came back.
    if (rawMessage.contains('hostAwayLive')) {
      return rawMessage.replaceAll(
          'hostAwayLive', ' ${LiveStrings.chatHostAwayLive.tr()} ');
    }
    if (rawMessage.contains('hostBackLive')) {
      return rawMessage.replaceAll(
          'hostBackLive', ' ${LiveStrings.chatHostBackLive.tr()} ');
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
    final line = liveChatLineFor(
      context,
      LiveMessage(type: message.text, data: {
        ...message.attributes,
        'senderName': _senderName,
        // the identity the transport proved for the line's publisher, put after the attributes so a line cannot name another: the lucky gifts
        // show a win line only for the person who won it
        'provenSenderId': message.senderIdentity ?? '',
      }),
      fontSize,
    );
    if (line == null && message.text == 'lucky_gift_winner') {
      return const SizedBox.shrink();
    }
    return line;
  }

  Padding _buildCommentBody(
    BuildContext context,
    Map<String, dynamic> value,
    Color getNameColor, {
    required double fontSize,
  }) {
    return Padding(
      padding: context.paddingAll(AppSpace.xs),
      child: SystemLines.isMarked(widget.message)
          ? Container(
              padding: context.paddingAll(AppSpace.xs),
              decoration: BoxDecoration(
                borderRadius: BorderRadius.circular(AppRadius.sm.r),
                color: AppRole.textSecondary.withValues(alpha: (0.25)),
              ),
              child: Text(
                _formattedText,
                style: context.bodyMedium
                    .size(fontSize)
                    .colorExt(AppRole.gold),
              ),
            )
          : widget.message?.text.contains("joinRoom") ?? false
          ? Container(
              padding: context.paddingAll(AppSpace.xs),
              decoration: BoxDecoration(
                borderRadius: BorderRadius.circular(AppRadius.sm.r),
                color: AppRole.textSecondary.withValues(alpha: (0.25)),
              ),
              child: Text.rich(
                _textStyle(
                  entranceEnteredLine(_senderName.sanitizedForDisplay),
                  mentionStyle: context.bodyMedium
                      .size(fontSize)
                      .colorExt(AppRole.gold),
                  defaultStyle: context.bodyMedium
                      .size(fontSize)
                      .colorExt(AppRole.onDark),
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
                                    .sanitizedForDisplay
                                    .replaceAll(" ", "_");
                                Navigator.of(context).push(
                                  LiveInRoomMessageInputBoard(
                                    mention: "@$name",
                                  ),
                                );
                              },
                              child: CacheImageWidget(
                                url: value['img']?.toString() ?? "",
                                height: 30.h,
                                width: 30.w,
                                shape: BoxShape.circle,
                                displayName: _senderName,
                              ),
                            ),
                            AppSpace.sm.wBox,
                            Expanded(
                              child: Column(
                                mainAxisAlignment: MainAxisAlignment.start,
                                crossAxisAlignment:
                                    CrossAxisAlignment.start,
                                children: [
                                  // Name and badges on ONE line. They used to
                                  // be two stacked rows above a third row for
                                  // the bubble, so every comment was three
                                  // stacked pieces — tall, and visibly
                                  // scattered exactly when the space is
                                  // tightest (a PK battle).
                                  Row(
                                    mainAxisAlignment: MainAxisAlignment.start,
                                    crossAxisAlignment:
                                        CrossAxisAlignment.center,
                                    children: [
                                      Flexible(
                                        child: GradientNameText(
                                          width: 110.w,
                                          // Chat rows: finite shimmer (3
                                          // sweeps) then static — dozens of
                                          // rows each shimmering forever burn
                                          // battery.
                                          shimmerLoop: 3,
                                          shimmer: widget
                                                      .message?.userData["name_color"] !=
                                                  null &&
                                              (widget.message?.userData["name_color"]
                                                          ?.toString() ??
                                                      '')
                                                  .startsWith('#'),
                                          text:
                                              _senderName,
                                          color: getNameColor,
                                          mainAxisAlignment:
                                              MainAxisAlignment.start,
                                          textAlign: TextAlign.center,
                                          textStyle: context.bodyMedium.w500
                                              .size(fontSize + 1)
                                              .colorExt(getNameColor),
                                        ),
                                      ),
                                      AppSpace.xs.wBox,
                                      // the VIP mark and the level pictures of the sender in the identity row: each in its own shape, never stretched
                                      IdentityRow(
                                        subject: _identityOf(),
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
                                          decoration: BoxDecoration(
                                            borderRadius: BorderRadius.circular(AppRadius.sm.r),
                                            color: AppRole.textSecondary
                                                .withValues(alpha: (0.25)),
                                          ),
                                          child: Padding(
                                            padding: context.paddingAll(AppSpace.xs),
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

  Widget _buildMessageBody(
    BuildContext context,
    double fontSize,
  ) {
    return Padding(
      padding: context.paddingSymmetric(horizontal: AppSpace.sm),
      child: Text.rich(
        _textStyle(
          _formattedText,
          mentionStyle: context.bodyMedium
              .size(fontSize)
              .colorExt(AppRole.gold),
          defaultStyle:
              context.bodyMedium.size(fontSize).colorExt(AppRole.onDark),
        ),
      ),
    );
  }

  static final RegExp _mentionRegex = RegExp(r'@\w+');

  TextSpan _textStyle(
    String text, {
    required TextStyle mentionStyle,
    required TextStyle defaultStyle,
  }) {
    final spans = <TextSpan>[];

    // Live comments/names are user-generated: lone UTF-16 surrogates here
    // abort the whole TextSpan build ("string is not well-formed UTF-16",
    // error widget instead of the chat line). Same guard the audio
    // MessagesView already applies via sanitizedForDisplay.
    final safeText = text.sanitizedForDisplay;

    safeText.splitMapJoin(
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
