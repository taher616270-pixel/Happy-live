import '../widgets/centered_notification.dart';
import 'dart:async';
import 'dart:convert';
import 'dart:math' as math;
import '../pk/pk_score_bar.dart';
import 'package:http/http.dart' as http;
import 'package:flutter/material.dart';

import 'package:happy_live/widgets/happy_network_image.dart';
import '../widgets/square_country_flag.dart';
import 'package:happy_live/widgets/room_info_sheet.dart';
import 'package:happy_live/widgets/room_level_sheet.dart';
import 'package:happy_live/room_settings/my_workers_api.dart';
import 'package:happy_live/room_settings/room_settings_controller.dart';
import 'package:happy_live/room_settings/pages/room_settings_page.dart';
import 'room_upgrade_page.dart';
import 'package:country_picker/country_picker.dart';
import 'package:flutter/services.dart';
import 'package:provider/provider.dart';
import 'package:happy_live/models/seat_state.dart';
import 'package:happy_live/models/mic_layout.dart';
import '../profile/edit_profile_page.dart' show countryFlagForProfileName;
import 'public_profile_page.dart';
import 'package:share_plus/share_plus.dart';
import '../contrib/contrib_api.dart';
import '../theme/app_themes.dart';
import '../chat/chats_page.dart';
import 'room_picture_icons.dart';
import 'room_page.dart';
import '../room_interactions/room_interactions.dart';

String _compactRoomNumber(double value) {
  if (value <= 0) return '0.0';
  String trim(double v) {
    final text = v.toStringAsFixed(1);
    return text.endsWith('.0') ? text.substring(0, text.length - 2) : text;
  }

  if (value >= 1000000) return '${trim(value / 1000000)}M';
  if (value >= 1000) return '${trim(value / 1000)}k';
  return trim(value);
}

class VoiceRoomDesignPreview extends StatefulWidget {
  static final Set<String> _openingRoomInfo = <String>{};

  const VoiceRoomDesignPreview({
    super.key,
    required this.room,
    required this.seats,
    this.speakerLevels = const <int, double>{},
    required this.onTapSeat,
    this.onJoinSeat,
    required this.isChangingSeat,
    this.pendingSeatNumbers = const <int>{},
    required this.audienceCount,
    this.audienceUsers = const [],
    this.chatMessagesPanel,
    this.ownerName = 'صاحب الغرفة',
    this.ownerAvatarUrl = '',
    this.ownerCountryName = '',
    this.isCurrentUserRoomOwner = false,
    this.canModerateUsers = false,
    this.selfMicMuted = false,
    this.onToggleSelfMic,
    this.speakerMuted = false,
    this.onToggleSpeaker,
    this.isOnSeat = false,
    this.onModerateUser,
    this.onModerateSeat,
    this.showRoomActions = false,
    this.onRoomActions,
    this.onRoomTools,
    this.onOpenEmoji,
    this.onMinimizeRoom,
    this.onCloseRoom,
    this.onPkReset,
    this.onPkStart,
    this.onPkOpen,
    this.onUpgradeRoom,
    this.onOpenGifts,
    this.onSendUserGift,
    this.onInviteToSeat,
    this.onPickChatImage,
    this.onOpenGames,
    this.onPlayInteraction,
    this.onRoomSettingsChanged,
    this.onRoomCoverChanged,
    required this.chatController,
    required this.chatFocusNode,
    required this.onSendChat,
    required this.accessToken,
    this.onOpenCannonRoom,
    this.isRoomDataReady = true,
    this.currentUserCode = '',
    this.roomGiftScores = const <String, int>{},
    this.isRoomGiftCounterActive = false,
    this.pkTeamMode = false,
    this.pkActive = false,
    this.pkVisualMode = false,
    this.pkStarted = false,
    this.pkBlueScore = 0,
    this.pkRedScore = 0,
    this.pkUserScores = const <String, int>{},
    this.pkTimerLabel = '05:00',
    this.pkStartingCountdown = false,
    this.pkStartHiding = false,
    this.pkStartHideDurationSeconds = 0.5,
    this.pkStartAnimation,
    this.pkChallengeTitle = 'تحدي PK',
    this.pkShowChallengeTitle = true,
    this.pkShowStartText = true,
    this.pkShowTimer = true,
    this.pkEnabled = true,
    this.pkSquareRadius = 26,
    this.pkSquareWidthPercent = 100,
    this.pkSquareHeight = 284,
    this.pkMediaOpacity = 0.85,
    this.normalMicBorderColor = '#FFFFFF',
    this.normalMicBorderWidth = 1.5,
    this.normalMicFillColor = '#FFFFFF',
    this.normalMicFillOpacity = 0.14,
    this.pkMicBorderColor = '#FFFFFF',
    this.pkMicBorderWidth = 2.4,
    this.pkMicFillColor = '#FFFFFF',
    this.pkMicFillOpacity = 0.12,
    this.pkBlueMicBorderColor = '#258BFF',
    this.pkRedMicBorderColor = '#FF4B5C',
    this.micStyleUrl = '',
    this.micChairStyleUrl = '',
    this.micLockStyleUrl = '',
    this.micCircleScale = 100,
    this.micChairScale = 100,
    this.micLockScale = 100,
    this.micCircleClarity = 100,
    this.micChairClarity = 100,
    this.micLockClarity = 100,
    this.micCircleOpacity = 100,
    this.micChairOpacity = 100,
    this.micLockOpacity = 100,
    this.pkSquareAnimation,
  });
  final Map<String, dynamic> room;
  final List<Map<String, dynamic>> seats;
  final Map<int, double> speakerLevels;
  final ValueChanged<int> onTapSeat;
  final ValueChanged<int>? onJoinSeat;
  final bool isChangingSeat;
  final Set<int> pendingSeatNumbers;
  final int audienceCount;
  final List<Map<String, dynamic>> audienceUsers;
  final Widget? chatMessagesPanel;
  final String ownerName;
  final String ownerAvatarUrl;
  final String ownerCountryName;
  final bool isCurrentUserRoomOwner;
  final bool canModerateUsers;
  final bool selfMicMuted;
  final Future<bool> Function()? onToggleSelfMic;
  final bool speakerMuted;
  final VoidCallback? onToggleSpeaker;
  final bool isOnSeat;
  final Future<bool> Function(String targetUserId, String action)?
      onModerateUser;
  final Future<bool> Function(int seatNumber, String action)? onModerateSeat;
  final bool showRoomActions;
  final VoidCallback? onRoomActions;
  final VoidCallback? onRoomTools;
  final VoidCallback? onOpenEmoji;
  final VoidCallback? onMinimizeRoom;
  final VoidCallback? onCloseRoom;
  final VoidCallback? onPkReset;
  final VoidCallback? onPkStart;
  final VoidCallback? onPkOpen;
  final Future<void> Function(String roomId, int level)? onUpgradeRoom;
  final VoidCallback? onOpenGifts;
  final Future<void> Function(Map<String, dynamic> user)? onSendUserGift;
  final Future<bool> Function(int seatNumber, Map<String, dynamic> target)?
      onInviteToSeat;
  final Future<void> Function()? onPickChatImage;
  final VoidCallback? onOpenGames;
  final ValueChanged<RoomInteractionKind>? onPlayInteraction;
  final VoidCallback? onRoomSettingsChanged;
  final ValueChanged<String>? onRoomCoverChanged;
  final TextEditingController chatController;
  final FocusNode chatFocusNode;
  final Future<void> Function() onSendChat;
  final String accessToken;
  final Future<void> Function(String roomId)? onOpenCannonRoom;

  /// True only after the authenticated room snapshot has loaded from the API.
  final bool isRoomDataReady;
  final String currentUserCode;
  final Map<String, int> roomGiftScores;
  final bool isRoomGiftCounterActive;
  final bool pkTeamMode;
  final bool pkActive;
  final bool pkVisualMode;
  final bool pkStarted;
  final int pkBlueScore;
  final int pkRedScore;
  final Map<String, int> pkUserScores;
  final String pkTimerLabel;
  final bool pkStartingCountdown;
  final bool pkStartHiding;
  final double pkStartHideDurationSeconds;
  final Widget? pkStartAnimation;
  final String pkChallengeTitle;
  final bool pkShowChallengeTitle;
  final bool pkShowStartText;
  final bool pkShowTimer;
  final bool pkEnabled;
  final double pkSquareRadius;
  final double pkSquareWidthPercent;
  final double pkSquareHeight;
  final double pkMediaOpacity;
  final String normalMicBorderColor;
  final double normalMicBorderWidth;
  final String normalMicFillColor;
  final double normalMicFillOpacity;
  final String pkMicBorderColor;
  final double pkMicBorderWidth;
  final String pkMicFillColor;
  final double pkMicFillOpacity;
  final String pkBlueMicBorderColor;
  final String pkRedMicBorderColor;
  final String micStyleUrl;
  final String micChairStyleUrl;
  final String micLockStyleUrl;
  final double micCircleScale;
  final double micChairScale;
  final double micLockScale;
  final double micCircleClarity;
  final double micChairClarity;
  final double micLockClarity;
  final double micCircleOpacity;
  final double micChairOpacity;
  final double micLockOpacity;
  final Widget? pkSquareAnimation;

  @override
  State<VoiceRoomDesignPreview> createState() => _VoiceRoomDesignPreviewState();
}

class _VoiceRoomDesignPreviewState extends State<VoiceRoomDesignPreview> {
  Map<String, dynamic> get room => widget.room;
  List<Map<String, dynamic>> get seats => widget.seats;
  Map<int, double> get speakerLevels => widget.speakerLevels;
  ValueChanged<int> get onTapSeat => widget.onTapSeat;
  ValueChanged<int>? get onJoinSeat => widget.onJoinSeat;
  bool get isChangingSeat => widget.isChangingSeat;
  Set<int> get pendingSeatNumbers => widget.pendingSeatNumbers;
  int get audienceCount => widget.audienceCount;
  List<Map<String, dynamic>> get audienceUsers => widget.audienceUsers;
  Widget? get chatMessagesPanel => widget.chatMessagesPanel;
  String get ownerName => widget.ownerName;
  String get ownerAvatarUrl => widget.ownerAvatarUrl;
  String get ownerCountryName => widget.ownerCountryName;
  bool get isCurrentUserRoomOwner => widget.isCurrentUserRoomOwner;
  bool get canModerateUsers => widget.canModerateUsers;
  bool get selfMicMuted => widget.selfMicMuted;
  Future<bool> Function()? get onToggleSelfMic => widget.onToggleSelfMic;
  bool get speakerMuted => widget.speakerMuted;
  VoidCallback? get onToggleSpeaker => widget.onToggleSpeaker;
  bool get isOnSeat => widget.isOnSeat;
  Future<bool> Function(String targetUserId, String action)?
      get onModerateUser => widget.onModerateUser;
  Future<bool> Function(int seatNumber, String action)? get onModerateSeat =>
      widget.onModerateSeat;
  bool get showRoomActions => widget.showRoomActions;
  VoidCallback? get onRoomActions => widget.onRoomActions;
  VoidCallback? get onRoomTools => widget.onRoomTools;
  VoidCallback? get onOpenEmoji => widget.onOpenEmoji;
  VoidCallback? get onMinimizeRoom => widget.onMinimizeRoom;
  VoidCallback? get onCloseRoom => widget.onCloseRoom;
  VoidCallback? get onPkReset => widget.onPkReset;
  VoidCallback? get onPkStart => widget.onPkStart;
  VoidCallback? get onPkOpen => widget.onPkOpen;
  Future<void> Function(String roomId, int level)? get onUpgradeRoom =>
      widget.onUpgradeRoom;
  VoidCallback? get onOpenGifts => widget.onOpenGifts;
  Future<void> Function(Map<String, dynamic> user)? get onSendUserGift =>
      widget.onSendUserGift;
  Future<bool> Function(int seatNumber, Map<String, dynamic> target)?
      get onInviteToSeat => widget.onInviteToSeat;
  Future<void> Function()? get onPickChatImage => widget.onPickChatImage;
  VoidCallback? get onOpenGames => widget.onOpenGames;
  ValueChanged<RoomInteractionKind>? get onPlayInteraction =>
      widget.onPlayInteraction;
  VoidCallback? get onRoomSettingsChanged => widget.onRoomSettingsChanged;
  ValueChanged<String>? get onRoomCoverChanged => widget.onRoomCoverChanged;
  TextEditingController get chatController => widget.chatController;
  FocusNode get chatFocusNode => widget.chatFocusNode;
  Future<void> Function() get onSendChat => widget.onSendChat;
  String get accessToken => widget.accessToken;
  Future<void> Function(String roomId)? get onOpenCannonRoom =>
      widget.onOpenCannonRoom;
  bool get isRoomDataReady => widget.isRoomDataReady;
  String get currentUserCode => widget.currentUserCode;
  Map<String, int> get roomGiftScores => widget.roomGiftScores;
  bool get isRoomGiftCounterActive => widget.isRoomGiftCounterActive;
  bool get pkTeamMode => widget.pkTeamMode;
  bool get pkActive => widget.pkActive;
  bool get pkVisualMode => widget.pkVisualMode;
  bool get pkStarted => widget.pkStarted;
  int get pkBlueScore => widget.pkBlueScore;
  int get pkRedScore => widget.pkRedScore;
  Map<String, int> get pkUserScores => widget.pkUserScores;
  String get pkTimerLabel => widget.pkTimerLabel;
  bool get pkStartingCountdown => widget.pkStartingCountdown;
  bool get pkStartHiding => widget.pkStartHiding;
  double get pkStartHideDurationSeconds => widget.pkStartHideDurationSeconds;
  Widget? get pkStartAnimation => widget.pkStartAnimation;
  String get pkChallengeTitle => widget.pkChallengeTitle;
  bool get pkShowChallengeTitle => widget.pkShowChallengeTitle;
  bool get pkShowStartText => widget.pkShowStartText;
  bool get pkShowTimer => widget.pkShowTimer;
  bool get pkEnabled => widget.pkEnabled;
  double get pkSquareRadius => widget.pkSquareRadius;
  double get pkSquareWidthPercent => widget.pkSquareWidthPercent;
  double get pkSquareHeight => widget.pkSquareHeight;
  double get pkMediaOpacity => widget.pkMediaOpacity;
  String get normalMicBorderColor => widget.normalMicBorderColor;
  double get normalMicBorderWidth => widget.normalMicBorderWidth;
  String get normalMicFillColor => widget.normalMicFillColor;
  double get normalMicFillOpacity => widget.normalMicFillOpacity;
  String get pkMicBorderColor => widget.pkMicBorderColor;
  double get pkMicBorderWidth => widget.pkMicBorderWidth;
  String get pkMicFillColor => widget.pkMicFillColor;
  double get pkMicFillOpacity => widget.pkMicFillOpacity;
  String get pkBlueMicBorderColor => widget.pkBlueMicBorderColor;
  String get pkRedMicBorderColor => widget.pkRedMicBorderColor;
  String get micStyleUrl => widget.micStyleUrl;
  String get micChairStyleUrl => widget.micChairStyleUrl;
  String get micLockStyleUrl => widget.micLockStyleUrl;
  double get micCircleScale => widget.micCircleScale;
  double get micChairScale => widget.micChairScale;
  double get micLockScale => widget.micLockScale;
  double get micCircleClarity => widget.micCircleClarity;
  double get micChairClarity => widget.micChairClarity;
  double get micLockClarity => widget.micLockClarity;
  double get micCircleOpacity => widget.micCircleOpacity;
  double get micChairOpacity => widget.micChairOpacity;
  double get micLockOpacity => widget.micLockOpacity;
  Widget? get pkSquareAnimation => widget.pkSquareAnimation;

  bool _minimized = false;
  Offset? _miniOffset;

  void _minimize() {
    if (_minimized) return;
    setState(() => _minimized = true);
  }

  void _restore() {
    if (!_minimized) return;
    setState(() => _minimized = false);
  }

  Map<String, dynamic>? _seatAt(int number) {
    for (final seat in seats) {
      if (seat['seatNumber'] == number) return seat;
    }
    return null;
  }

  String get _name => (room['name'] ?? 'غرفة صوتية').toString();
  String get _id => (room['roomCode'] ?? room['id'] ?? '').toString();

  /// The public number shown in the header capsule: the room owner's
  /// userCode (TGParty uidOwnerRoom), falling back to the room code
  /// only while an older snapshot carries no owner code.
  String get _ownerCode {
    final owner = room['owner'];
    if (owner is Map) {
      for (final key in ['userCode', 'code', 'uidOwnerRoom', 'publicId']) {
        final value = (owner[key] ?? '').toString().trim();
        if (value.isNotEmpty && value != 'null') return value;
      }
    }
    final flat = _roomInfoString(
        ['ownerUserCode', 'uidOwnerRoom', 'owner_code', 'ownerCode']);
    return flat.isNotEmpty ? flat : _id;
  }

  String get _coverUrl =>
      _roomInfoString(['imageUrl', 'image_url', 'coverUrl', 'cover_url']);

  /// TGParty background: the room's own background picture, else its
  /// cover at full strength — no dimming and no palette gradient.
  String? get _backgroundUrl {
    for (final key in [
      'background',
      'backgroundUrl',
      'roomBackground',
      'room_background'
    ]) {
      final value = (room[key] ?? '').toString().trim();
      if (value.startsWith('https://')) return value;
    }
    return null;
  }

  /// The purple stage of the reference picture, drawn from the
  /// picture itself and shipped inside the app; a room background
  /// the owner uploaded still wins over it.
  Widget _stageBackground() => _backgroundUrl == null
      ? Image.asset('assets/tgparty/rooms/stage_background.jpg',
          fit: BoxFit.cover)
      : HappyNetworkImage(_backgroundUrl!, fit: BoxFit.cover);

  String get _levelBadgeUrl =>
      _roomInfoString(['levelBadgeUrl', 'level_badge_url']);

  bool get _roomLocked => room['locked'] == true || room['isLocked'] == true;

  // Resolve the active TGParty mode: an explicit micLayoutId wins,
  // then the room mode, then the stored seat count; the classic 9
  // is the default. Legacy ids resolve inside micLayoutById.
  String get _micLayoutId {
    final configuredId =
        _roomInfoString(['micLayoutId', 'mic_layout_id']).trim().toLowerCase();
    if (configuredId.isNotEmpty) return configuredId;
    final mode = room['mode'];
    if (mode != null && mode.toString().trim().isNotEmpty) {
      return mode.toString().trim().toLowerCase();
    }
    final micCount =
        int.tryParse(_roomInfoString(['micCount', 'mic_count'], '0')) ?? 0;
    return micCount > 0 ? 'm$micCount' : 'm22';
  }

  @override
  Widget build(BuildContext context) {
    if (_minimized) return _miniWindow(context);
    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop) _showSaveLeaveDialog(context);
      },
      child: _roomScreen(context),
    );
  }

  /// The minimized room (room_shell_layer / room_minimizer): the room
  /// shrinks to a floating window over a dimmed stage, draggable,
  /// snapping to the nearest edge; tapping it restores the room with
  /// the session untouched, the corner button leaves for real.
  Widget _miniWindow(BuildContext context) {
    final size = MediaQuery.sizeOf(context);
    final padding = MediaQuery.paddingOf(context);
    const miniWidth = 132.0;
    const miniHeight = 168.0;
    final offset =
        _miniOffset ?? Offset(size.width - miniWidth - 12, padding.top + 90);
    final left = offset.dx.clamp(0.0, size.width - miniWidth).toDouble();
    final top = offset.dy
        .clamp(padding.top, size.height - miniHeight - padding.bottom)
        .toDouble();
    return Directionality(
      textDirection: TextDirection.rtl,
      child: Scaffold(
        backgroundColor: const Color(0xFF120826),
        body: Stack(children: [
          Positioned.fill(
              child: Opacity(opacity: 0.35, child: _stageBackground())),
          Positioned(
            left: left,
            top: top,
            child: GestureDetector(
              onPanUpdate: (details) => setState(() {
                _miniOffset = Offset(
                  (left + details.delta.dx)
                      .clamp(0.0, size.width - miniWidth)
                      .toDouble(),
                  (top + details.delta.dy)
                      .clamp(padding.top,
                          size.height - miniHeight - padding.bottom)
                      .toDouble(),
                );
              }),
              onPanEnd: (_) => setState(() {
                final snapLeft = left + miniWidth / 2 < size.width / 2;
                _miniOffset =
                    Offset(snapLeft ? 12 : size.width - miniWidth - 12, top);
              }),
              onTap: _restore,
              child: RoomMiniWindow(
                name: _name,
                ownerCode: _ownerCode,
                coverUrl: _coverUrl,
                onClose: () {
                  setState(() => _minimized = false);
                  onCloseRoom?.call();
                },
              ),
            ),
          ),
        ]),
      ),
    );
  }

  Widget _roomScreen(BuildContext context) => Directionality(
        textDirection: TextDirection.rtl,
        child: Scaffold(
          // Dark violet stage colour while no background picture exists.
          backgroundColor: const Color(0xFF1D0B3D),
          resizeToAvoidBottomInset: false,
          body: Stack(
            fit: StackFit.expand,
            children: [
              Positioned.fill(child: _stageBackground()),
              SafeArea(
                bottom: false,
                child: isRoomDataReady
                    ? Column(
                        children: [
                          _header(context),
                          _subHeader(context),
                          const SizedBox(height: 6),
                          if (pkVisualMode)
                            _buildPkRoomView(context)
                          else
                            _seats(context),
                          _roomIntroBlock(context),
                          Expanded(
                            child: chatMessagesPanel == null
                                ? const SizedBox.shrink()
                                : Align(
                                    alignment: Alignment.topRight,
                                    child: Container(
                                      width: MediaQuery.sizeOf(context).width *
                                          0.70,
                                      margin: const EdgeInsets.only(right: 8),
                                      decoration: BoxDecoration(
                                        color: Colors.white
                                            .withValues(alpha: 0.16),
                                        borderRadius: BorderRadius.circular(8),
                                      ),
                                      child: chatMessagesPanel!,
                                    ),
                                  ),
                          ),
                          _bottomBar(context),
                          SizedBox(
                              height:
                                  MediaQuery.of(context).viewPadding.bottom +
                                      8),
                        ],
                      )
                    : _loadingRoomContent(context),
              ),
              // Side room-navigation arrows of the reference picture:
              // dark circles at the middle of both edges, opening the
              // more-rooms panel.
              if (isRoomDataReady && !pkVisualMode) ...[
                Positioned(
                  left: 6,
                  top: MediaQuery.sizeOf(context).height * 0.49,
                  child: _sideArrow(context, '<'),
                ),
                Positioned(
                  right: 6,
                  top: MediaQuery.sizeOf(context).height * 0.49,
                  child: _sideArrow(context, '>'),
                ),
              ],
            ],
          ),
        ),
      );

  Widget _sideArrow(BuildContext context, String glyph) => InkWell(
        onTap: () => _showSaveLeaveDialog(context),
        customBorder: const CircleBorder(),
        child: Container(
          width: 36,
          height: 36,
          alignment: Alignment.center,
          decoration: BoxDecoration(
            color: Colors.black.withValues(alpha: 0.45),
            shape: BoxShape.circle,
          ),
          child: Icon(
              glyph == '<' ? Icons.chevron_left : Icons.chevron_right,
              color: Colors.white,
              size: 22),
        ),
      );

  /// During entry, expose only the room identity tile and the close control.
  /// Mic seats, chat, gifts and every other action wait for the DB snapshot.
  Widget _buildPkRoomView(BuildContext context) {
    final calculatedBlueScore = pkBlueScore;
    final calculatedRedScore = pkRedScore;

    final roomLayout = micLayoutById(_micLayoutId);
    final overflowSlots = <MicSeat>[];
    for (final row in roomLayout.rows) {
      for (final slot in row.whereType<MicSeat>()) {
        if (roomLayout.seatNumber(slot) > 12) overflowSlots.add(slot);
      }
    }
    overflowSlots.sort(
      (a, b) => roomLayout.seatNumber(a).compareTo(roomLayout.seatNumber(b)),
    );

    final squareHeight = pkSquareHeight.clamp(240.0, 500.0).toDouble();
    final squareWidth = MediaQuery.sizeOf(context).width *
        (pkSquareWidthPercent.clamp(50.0, 100.0).toDouble() / 100);
    return SizedBox(
      height: squareHeight + (overflowSlots.isNotEmpty ? 92 : 0),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          SizedBox(
            height: squareHeight,
            child: Stack(
              clipBehavior: Clip.none,
              children: [
                // Team panels touch the score strip with no vertical gap.
                Positioned(
                  top: 6,
                  left: 0,
                  right: 0,
                  child: Align(
                    alignment: Alignment.topCenter,
                    child: SizedBox(
                      width: squareWidth,
                      height: squareHeight,
                      child: Container(
                        margin: const EdgeInsets.only(top: 6),
                        child: Stack(
                          children: [
                            if (pkSquareAnimation != null)
                              Positioned.fill(
                                child: ClipRRect(
                                  borderRadius: BorderRadius.only(
                                    bottomLeft: Radius.circular(pkSquareRadius),
                                    bottomRight:
                                        Radius.circular(pkSquareRadius),
                                  ),
                                  child: IgnorePointer(
                                    child: Opacity(
                                      // The uploaded PK square replaces the fallback panel.
                                      // Full opacity prevents the old blue/red panel ghosting through it.
                                      opacity: 1.0,
                                      child: pkSquareAnimation!,
                                    ),
                                  ),
                                ),
                              ),
                            Padding(
                              padding: const EdgeInsets.fromLTRB(4, 16, 4, 10),
                              child: Column(
                                mainAxisAlignment: MainAxisAlignment.start,
                                children: [
                                  Transform.translate(
                                    offset: const Offset(0, 13),
                                    child: Row(
                                      textDirection: TextDirection.ltr,
                                      mainAxisAlignment:
                                          MainAxisAlignment.spaceAround,
                                      children: [
                                        _buildPkSeatCell(context, 4),
                                        _buildPkSeatCell(context, 3),
                                        _buildPkSeatCell(context, 2),
                                        _buildPkSeatCell(context, 1),
                                      ],
                                    ),
                                  ),
                                  const SizedBox(height: 14),
                                  Row(
                                    textDirection: TextDirection.ltr,
                                    mainAxisAlignment:
                                        MainAxisAlignment.spaceAround,
                                    children: [
                                      _buildPkSeatCell(context, 8),
                                      _buildPkSeatCell(context, 7),
                                      _buildPkSeatCell(context, 6),
                                      _buildPkSeatCell(context, 5),
                                    ],
                                  ),
                                  const SizedBox(height: 7),
                                  Transform.translate(
                                    offset: const Offset(0, -3),
                                    child: Row(
                                      textDirection: TextDirection.ltr,
                                      mainAxisAlignment:
                                          MainAxisAlignment.spaceAround,
                                      children: [
                                        _buildPkSeatCell(context, 12),
                                        _buildPkSeatCell(context, 11),
                                        _buildPkSeatCell(context, 10),
                                        _buildPkSeatCell(context, 9),
                                      ],
                                    ),
                                  ),
                                ],
                              ),
                            ),
                          ],
                        ),
                      ),
                    ),
                  ),
                ),
                // PK score strip: dynamic score calculation, scrolling arrows, moving center glowing capsule
                Positioned(
                  top: -4,
                  left: 0,
                  right: 0,
                  child: PkScoreBar(
                    blue: calculatedBlueScore,
                    red: calculatedRedScore,
                    tab: pkStarted
                        ? GestureDetector(
                            behavior: HitTestBehavior.opaque,
                            onTap: onPkOpen,
                            child: Row(
                              mainAxisSize: MainAxisSize.min,
                              children: [
                                const Text(
                                  '<',
                                  style: TextStyle(
                                    color: Color(0x99B8B8C2),
                                    fontSize: 18,
                                    fontWeight: FontWeight.w500,
                                    height: 1,
                                  ),
                                ),
                                const SizedBox(width: 4),
                                if (pkShowTimer)
                                  Text(
                                    pkTimerLabel,
                                    style: const TextStyle(
                                      color: Colors.white,
                                      fontSize: 14,
                                      fontWeight: FontWeight.bold,
                                      letterSpacing: 0.5,
                                    ),
                                  ),
                                const SizedBox(width: 6),
                                Transform.translate(
                                  offset: const Offset(-3, 0),
                                  child: Transform.rotate(
                                    angle: -0.12,
                                    child: const Text(
                                      'P',
                                      style: TextStyle(
                                        color: Color(0xFF4D91FF),
                                        fontSize: 16,
                                        fontWeight: FontWeight.w900,
                                        shadows: [
                                          Shadow(
                                              color: Color(0xFFB6D2FF),
                                              offset: Offset(-1, -1),
                                              blurRadius: 1),
                                          Shadow(
                                              color: Color(0xFF173E9A),
                                              offset: Offset(1, 2),
                                              blurRadius: 2),
                                        ],
                                      ),
                                    ),
                                  ),
                                ),
                                const SizedBox(width: 1),
                                Transform.rotate(
                                  angle: -0.12,
                                  child: const Text(
                                    'K',
                                    style: TextStyle(
                                      color: Color(0xFFFF4B9A),
                                      fontSize: 16,
                                      fontWeight: FontWeight.w900,
                                      shadows: [
                                        Shadow(
                                            color: Color(0xFFFFB1D1),
                                            offset: Offset(-1, -1),
                                            blurRadius: 1),
                                        Shadow(
                                            color: Color(0xFF8A174F),
                                            offset: Offset(1, 2),
                                            blurRadius: 2),
                                      ],
                                    ),
                                  ),
                                ),
                              ],
                            ),
                          )
                        : null,
                  ),
                ),
                if (pkStartingCountdown && pkShowStartText)
                  Positioned.fill(
                    child: IgnorePointer(
                      child: Center(
                        child: AnimatedOpacity(
                          opacity: pkStartHiding ? 0 : 1,
                          duration: Duration(
                              milliseconds:
                                  (pkStartHideDurationSeconds * 1000).round()),
                          curve: Curves.easeOut,
                          child: TweenAnimationBuilder<double>(
                            tween: Tween<double>(begin: 0.65, end: 1),
                            duration: const Duration(milliseconds: 550),
                            curve: Curves.elasticOut,
                            builder: (context, scale, child) =>
                                Transform.scale(scale: scale, child: child),
                            child: pkStartAnimation ??
                                DecoratedBox(
                                  decoration: BoxDecoration(
                                    color: HL.c(0xCC101018),
                                    borderRadius: BorderRadius.circular(12),
                                    border: Border.all(
                                        color: Colors.white
                                            .withValues(alpha: 0.75),
                                        width: 1.5),
                                    boxShadow: const [
                                      BoxShadow(
                                          color: Color(0xAA4F78FF),
                                          blurRadius: 24,
                                          spreadRadius: 2),
                                      BoxShadow(
                                          color: Color(0x66FF4B9A),
                                          blurRadius: 14),
                                    ],
                                  ),
                                  child: const Padding(
                                    padding: EdgeInsets.symmetric(
                                        horizontal: 28, vertical: 12),
                                    child: Text('START',
                                        style: TextStyle(
                                            color: Colors.white,
                                            fontSize: 27,
                                            fontWeight: FontWeight.w900,
                                            letterSpacing: 3)),
                                  ),
                                ),
                          ),
                        ),
                      ),
                    ),
                  ),
                if (!pkStarted && !pkStartingCountdown && pkEnabled)
                  Positioned(
                    top: 12,
                    left: 0,
                    right: 0,
                    child: Center(
                      child: GestureDetector(
                        behavior: HitTestBehavior.opaque,
                        onTap: onPkStart,
                        child: const StartPkButton(),
                      ),
                    ),
                  ),
              ],
            ),
          ),
          if (overflowSlots.isNotEmpty)
            Transform.translate(
              offset: const Offset(0, 20),
              child: SizedBox(
                height: 72,
                child: Directionality(
                  textDirection: TextDirection.rtl,
                  child: SingleChildScrollView(
                    scrollDirection: Axis.horizontal,
                    physics: const BouncingScrollPhysics(),
                    child: Row(
                      mainAxisSize: MainAxisSize.min,
                      children: overflowSlots.map((slot) {
                        final number = roomLayout.seatNumber(slot);
                        return Padding(
                          padding: const EdgeInsetsDirectional.only(end: 5),
                          child: SizedBox(
                            width: 58,
                            child: _seatCell(context, number, diameter: 40),
                          ),
                        );
                      }).toList(),
                    ),
                  ),
                ),
              ),
            ),
        ],
      ),
    );
  }

  Widget _buildPkSeatCell(BuildContext context, int seatNumber) {
    return Selector<SeatStateStore, SeatState>(
      selector: (context, store) =>
          store.seats[seatNumber] ?? SeatState.empty(seatNumber),
      builder: (context, seatState, _) {
        final userId = seatState.userId;
        final pkPoints = pkUserScores[userId] ?? 0;
        final isBlueTeamSeat = const [3, 4, 7, 8, 11, 12].contains(seatNumber);
        return SizedBox(
          width: 58,
          child: Stack(
            clipBehavior: Clip.none,
            children: [
              _seatCell(context, seatNumber, diameter: 46),
              if (seatState.occupied && pkPoints > 0)
                Positioned(
                  top: -8,
                  right: -7,
                  child: Container(
                    constraints: const BoxConstraints(minWidth: 25),
                    padding:
                        const EdgeInsets.symmetric(horizontal: 5, vertical: 2),
                    decoration: BoxDecoration(
                      color: isBlueTeamSeat
                          ? const Color(0xFF244BDA)
                          : const Color(0xFFB51E58),
                      borderRadius: BorderRadius.circular(9),
                      border: Border.all(
                          color: Colors.white.withValues(alpha: .85),
                          width: .7),
                    ),
                    child: Text(
                      pkPoints >= 1000000
                          ? '${(pkPoints / 1000000).toStringAsFixed(1)}M'
                          : pkPoints >= 1000
                              ? '${(pkPoints / 1000).toStringAsFixed(1)}K'
                              : pkPoints.toString(),
                      textAlign: TextAlign.center,
                      style: const TextStyle(
                          color: Colors.white,
                          fontSize: 8,
                          fontWeight: FontWeight.w900,
                          height: 1.1),
                    ),
                  ),
                ),
            ],
          ),
        );
      },
    );
  }

  Widget _loadingRoomContent(BuildContext context) {
    final image =
        _coverUrl.startsWith('https://') ? _coverUrl : ownerAvatarUrl.trim();
    return Padding(
      padding: const EdgeInsets.fromLTRB(12, 8, 12, 0),
      child: Row(
        textDirection: TextDirection.rtl,
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Container(
            width: 165,
            height: 50,
            padding: const EdgeInsets.all(4),
            decoration: BoxDecoration(
              color: Colors.black.withValues(alpha: 0.25),
              borderRadius: BorderRadius.circular(25),
            ),
            child: Row(children: [
              ClipRRect(
                borderRadius: BorderRadius.circular(9),
                child: SizedBox(
                  width: 40,
                  height: 40,
                  child: image.startsWith('https://')
                      ? HappyNetworkImage(image, fit: BoxFit.cover)
                      : const ColoredBox(color: Colors.white12),
                ),
              ),
              const SizedBox(width: 6),
              Expanded(
                child: Column(
                  mainAxisAlignment: MainAxisAlignment.center,
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(_name,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: const TextStyle(
                            color: Colors.white,
                            fontSize: 12,
                            fontWeight: FontWeight.w500)),
                    Text('ID: $_ownerCode',
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style:
                            const TextStyle(color: Colors.white, fontSize: 12)),
                  ],
                ),
              ),
            ]),
          ),
          const Spacer(),
          InkWell(
            onTap: () => _showSaveLeaveDialog(context),
            customBorder: const CircleBorder(),
            child: const Padding(
              padding: EdgeInsets.all(6),
              child: RoomPictureIcon('exit_room_icon', size: 26),
            ),
          ),
        ],
      ),
    );
  }

  String _roomInfoString(List<String> keys, [String fallback = '']) {
    for (final key in keys) {
      final value = room[key]?.toString().trim() ?? '';
      if (value.isNotEmpty && value != 'null') return value;
    }
    return fallback;
  }

  int _roomInfoIntFrom(Map<String, dynamic> source, List<String> keys,
      [int fallback = 0]) {
    for (final key in keys) {
      final value = source[key];
      if (value is num) return value.toInt();
      final parsed = int.tryParse(value?.toString() ?? '');
      if (parsed != null) return parsed;
    }
    return fallback;
  }

  int _roomInfoInt(List<String> keys, [int fallback = 0]) {
    for (final key in keys) {
      final value = room[key];
      if (value is num) return value.toInt();
      final parsed = int.tryParse(value?.toString() ?? '');
      if (parsed != null) return parsed;
    }
    return fallback;
  }

  Future<Map<String, dynamic>?> _loadAccountProfile(String userId) async {
    final id = userId.trim();
    if (id.isEmpty || accessToken.trim().isEmpty) return null;
    try {
      final response = await http.get(
        Uri.parse(
            'https://happy-live-api.taher616270.workers.dev/api/v1/users/${Uri.encodeComponent(id)}/profile'),
        headers: {'Authorization': 'Bearer $accessToken'},
      ).timeout(const Duration(seconds: 12));
      if (response.statusCode != 200) return null;
      final decoded = jsonDecode(response.body);
      if (decoded is! Map ||
          decoded['ok'] != true ||
          decoded['profile'] is! Map) {
        return null;
      }
      return Map<String, dynamic>.from(decoded['profile'] as Map);
    } catch (_) {
      return null;
    }
  }

  String _profileValue(Map<String, dynamic>? profile, List<String> keys) {
    if (profile == null) return '';
    for (final key in keys) {
      final value = profile[key]?.toString().trim() ?? '';
      if (value.isNotEmpty && value != 'null') return value;
    }
    return '';
  }

  Future<void> _openRoomLevelSheet(
    BuildContext context,
    Map<String, dynamic> room,
  ) async {
    // Always read the latest counters from the authenticated room snapshot.
    // This same path is used by both the level chip and the room-info shortcut.
    final levelRoom = Map<String, dynamic>.from(room);
    final roomId = (room['id'] ?? room['roomId'] ?? room['room_id'] ?? '')
        .toString()
        .trim();
    if (roomId.isNotEmpty && accessToken.trim().isNotEmpty) {
      try {
        final response = await http.get(
          Uri.parse(
              'https://happy-live-api.taher616270.workers.dev/api/v1/rooms/${Uri.encodeComponent(roomId)}/seats'),
          headers: {'Authorization': 'Bearer $accessToken'},
        ).timeout(const Duration(seconds: 12));
        if (response.statusCode == 200) {
          final payload = jsonDecode(response.body);
          if (payload is Map && payload['room'] is Map) {
            levelRoom.addAll(Map<String, dynamic>.from(payload['room'] as Map));
          } else {
            debugPrint('[room-level] room snapshot missing room payload');
          }
        } else {
          debugPrint(
              '[room-level] snapshot returned HTTP ${response.statusCode}');
        }
      } catch (error) {
        debugPrint('[room-level] fresh experience snapshot failed: $error');
      }
    }
    if (!context.mounted) return;
    final exp =
        _roomInfoIntFrom(levelRoom, ['experienceExp', 'experience_exp'], 0);
    final level =
        _roomInfoIntFrom(levelRoom, ['experienceLevel', 'experience_level'], 1)
            .clamp(1, 2147483647)
            .toInt();
    final nextExp = _roomInfoIntFrom(
      levelRoom,
      ['experienceNextLevelExp', 'experience_next_level_exp'],
      roomLevelRequiredExpForLevel(level + 1),
    ).clamp(1, 2147483647).toInt();
    final dailyMax = _roomInfoIntFrom(
      levelRoom,
      ['dailyExperienceMax', 'daily_experience_max'],
      14000000,
    ).clamp(1, 14000000).toInt();
    final breakdown = levelRoom['dailyExperienceBreakdown'] is Map
        ? Map<String, dynamic>.from(
            levelRoom['dailyExperienceBreakdown'] as Map)
        : <String, dynamic>{};
    final dailyMicExp = _roomInfoIntFrom(
      levelRoom,
      ['dailyMicExperienceExp', 'daily_mic_experience_exp'],
      _roomInfoIntFrom(breakdown, ['microphone'], 0),
    ).clamp(0, 1000000).toInt();
    final dailyGiftExp = _roomInfoIntFrom(
      levelRoom,
      ['dailyGiftExperienceExp', 'daily_gift_experience_exp'],
      _roomInfoIntFrom(breakdown, ['gifts'], 0),
    ).clamp(0, 13000000).toInt();
    // The daily total is explicitly the sum of the two active earning tasks.
    final dailyExp = (dailyMicExp + dailyGiftExp).clamp(0, dailyMax).toInt();
    final serverDailyExp = _roomInfoIntFrom(
      levelRoom,
      ['dailyExperienceExp', 'daily_experience_exp'],
      _roomInfoIntFrom(breakdown, ['total'], dailyExp),
    ).clamp(0, dailyMax).toInt();
    final resetSeconds = _roomInfoIntFrom(
      levelRoom,
      ['dailyResetInSeconds', 'daily_reset_in_seconds'],
      0,
    ).clamp(0, 86400).toInt();
    final image =
        (levelRoom['imageUrl'] ?? levelRoom['image_url'] ?? '').toString();
    await showRoomLevelSheet(
      context,
      RoomLevelData(
        level: level,
        roomName: _name,
        roomId: _id,
        roomAvatar: image.startsWith('http') ? NetworkImage(image) : null,
        exp: exp,
        nextLevelExp: nextExp,
        dailyExpCurrent: serverDailyExp.toString(),
        dailyExpMax: '14m',
        dailyRatio: serverDailyExp / dailyMax,
        dailyResetIn: resetSeconds > 0 ? Duration(seconds: resetSeconds) : null,
        tasks: [
          ExpTask(
            title: 'اخذ المقعد',
            desc:
                '+600 نقاط خبرة الغرفة/5 دقائق المستخدمين الجدد: +1200 نقاط خبرة الغرفة/5 دقائق',
            current: dailyMicExp.toString(),
            max: '1m',
            icon: Icons.mic,
            ratio: dailyMicExp / 1000000,
          ),
          ExpTask(
            title: 'ارسل الهدايا في الغرفة',
            desc:
                '+1 نقاط خبرة الغرفة / 1 عملة ذهبية (خلال المبارزة: +2 نقاط خبرة الغرفة / 1 عملة ذهبية)',
            current: dailyGiftExp.toString(),
            max: '13m',
            icon: Icons.card_giftcard,
            ratio: dailyGiftExp / 13000000,
          ),
        ],
        perkGroups: kSamplePerks,
      ),
    );
  }

  Future<void> _openRoomInfo(BuildContext context) async {
    final roomKey =
        _id.trim().isEmpty ? 'room:${identityHashCode(room)}' : _id.trim();
    if (!VoiceRoomDesignPreview._openingRoomInfo.add(roomKey)) return;
    try {
      final image =
          _roomInfoString(['imageUrl', 'image_url', 'coverUrl', 'cover_url']);
      final ownerData = room['owner'] is Map
          ? Map<String, dynamic>.from(room['owner'] as Map)
          : room['roomOwner'] is Map
              ? Map<String, dynamic>.from(room['roomOwner'] as Map)
              : room['room_owner'] is Map
                  ? Map<String, dynamic>.from(room['room_owner'] as Map)
                  : <String, dynamic>{};

      // Room data supplies only account identifiers and room roles.
      // Names, avatars and public IDs always come from the app's user profile API.
      final resolvedOwnerUserId = (ownerData['id'] ??
              ownerData['userId'] ??
              ownerData['user_id'] ??
              ownerData['uid'] ??
              _roomInfoString(
                  ['ownerId', 'owner_id', 'ownerUserId', 'owner_user_id']))
          .toString()
          .trim();

      final members = <RoomMember>[];
      final memberIndexes = <String, int>{};

      String memberValue(Map<String, dynamic> data, List<String> keys) {
        for (final key in keys) {
          final value = data[key]?.toString().trim() ?? '';
          if (value.isNotEmpty && value != 'null') return value;
        }
        return '';
      }

      void addRoomMember(Map<String, dynamic> data,
          {String fallbackRole = 'عضو'}) {
        final profile = data['profile'] is Map
            ? Map<String, dynamic>.from(data['profile'] as Map)
            : data;
        final userId = memberValue(data, [
          'userId',
          'user_id',
          'uid',
          'accountId',
          'account_id',
          'id'
        ]).isNotEmpty
            ? memberValue(data,
                ['userId', 'user_id', 'uid', 'accountId', 'account_id', 'id'])
            : memberValue(profile, ['userId', 'user_id', 'uid', 'id']);
        final avatarUrl = memberValue(profile, [
          'avatarUrl',
          'avatar_url',
          'avatar',
          'photoUrl',
          'photo_url',
          'profileImage',
          'profile_image',
          'imageUrl',
          'image_url',
          'picture'
        ]);
        final name = memberValue(
            profile, ['name', 'displayName', 'display_name', 'username']);
        final publicId = memberValue(profile, [
          'userCode',
          'user_code',
          'happy_id',
          'gabo_id',
          'publicId',
          'public_id'
        ]);
        if (userId.isEmpty && avatarUrl.isEmpty && name.isEmpty) return;

        final role =
            memberValue(data, ['role', 'roleName', 'role_name']).isEmpty
                ? fallbackRole
                : memberValue(data, ['role', 'roleName', 'role_name']);
        final isOwner = data['isOwner'] == true ||
            data['isRoomOwner'] == true ||
            data['is_room_owner'] == true ||
            data['is_owner'] == true ||
            role.toLowerCase() == 'owner' ||
            role == 'المالك';
        final isModerator = data['isRoomModerator'] == true ||
            data['is_room_moderator'] == true ||
            role.toLowerCase() == 'moderator' ||
            role == 'مشرف' ||
            role == 'مشرفة';
        final resolvedRole = isOwner
            ? 'المالك'
            : isModerator
                ? 'مشرف'
                : role;
        final member = RoomMember(
          avatarUrl: avatarUrl,
          role: resolvedRole,
          isOwner: isOwner,
          name: name,
          id: publicId,
          userId: userId,
        );
        final key = userId.isNotEmpty
            ? userId
            : (publicId.isNotEmpty ? 'code:$publicId' : 'name:$name');
        final existingIndex = memberIndexes[key];
        if (existingIndex != null) {
          final existing = members[existingIndex];
          members[existingIndex] = RoomMember(
            avatarUrl: existing.avatarUrl.isNotEmpty
                ? existing.avatarUrl
                : member.avatarUrl,
            role: member.isOwner
                ? member.role
                : (member.role == 'مشرف' ? member.role : existing.role),
            isOwner: existing.isOwner || member.isOwner,
            name: existing.name.isNotEmpty ? existing.name : member.name,
            id: existing.id.isNotEmpty ? existing.id : member.id,
            userId:
                existing.userId.isNotEmpty ? existing.userId : member.userId,
          );
        } else {
          memberIndexes[key] = members.length;
          members.add(member);
        }
      }

      final rawMembers =
          room['members'] ?? room['roomMembers'] ?? room['room_members'];
      if (rawMembers is List) {
        for (final item in rawMembers) {
          if (item is Map) {
            addRoomMember(Map<String, dynamic>.from(item));
          }
        }
      }

      // Include currently seated speakers and listeners: their live room
      // payloads carry avatar URLs even when room.members has only IDs.
      for (final seat in seats) {
        final hasUser = seat['userId'] != null ||
            seat['user_id'] != null ||
            seat['uid'] != null;
        if (hasUser) addRoomMember(seat, fallbackRole: 'متحدث');
      }
      for (final user in audienceUsers) {
        addRoomMember(user, fallbackRole: 'مستمع');
      }

      // The room payload often contains only the owner's ID, not their
      // profile fields. Fetch the authenticated public profile so the room
      // information sheet receives the saved country instead of an empty flag.
      final fetchedOwnerProfile =
          await _loadAccountProfile(resolvedOwnerUserId);
      final ownerProfile = <String, dynamic>{
        ...ownerData,
        if (ownerData['profile'] is Map)
          ...Map<String, dynamic>.from(ownerData['profile'] as Map),
        if (fetchedOwnerProfile != null) ...fetchedOwnerProfile,
      };
      final ownerIndex = members.indexWhere((member) =>
          member.isOwner ||
          (resolvedOwnerUserId.isNotEmpty &&
              member.userId == resolvedOwnerUserId));
      final ownerMember = RoomMember(
        avatarUrl: _profileValue(ownerProfile, [
          'avatarUrl',
          'avatar_url',
          'avatar',
          'photoUrl',
          'photo_url',
          'profileImage',
          'profile_image',
          'imageUrl',
          'image_url'
        ]).isNotEmpty
            ? _profileValue(ownerProfile, [
                'avatarUrl',
                'avatar_url',
                'avatar',
                'photoUrl',
                'photo_url',
                'profileImage',
                'profile_image',
                'imageUrl',
                'image_url'
              ])
            : ownerAvatarUrl,
        role: 'المالك',
        isOwner: true,
        name:
            _profileValue(ownerProfile, ['name', 'displayName', 'display_name'])
                    .isNotEmpty
                ? _profileValue(
                    ownerProfile, ['name', 'displayName', 'display_name'])
                : ownerName,
        id: _profileValue(
            ownerProfile, ['userCode', 'user_code', 'happy_id', 'gabo_id']),
        userId: resolvedOwnerUserId,
      );
      if (ownerIndex >= 0) {
        final existing = members[ownerIndex];
        members[ownerIndex] = RoomMember(
          avatarUrl: ownerMember.avatarUrl.isNotEmpty
              ? ownerMember.avatarUrl
              : existing.avatarUrl,
          role: 'المالك',
          isOwner: true,
          name: ownerMember.name.isNotEmpty ? ownerMember.name : existing.name,
          id: ownerMember.id.isNotEmpty ? ownerMember.id : existing.id,
          userId: ownerMember.userId.isNotEmpty
              ? ownerMember.userId
              : existing.userId,
        );
      } else {
        members.insert(0, ownerMember);
      }

      final ownerCountryName = _profileValue(
        ownerProfile,
        [
          'countryName',
          'country_name',
          'country',
          'countryDisplayName',
          'country_display_name',
          'countryCode',
          'country_code',
          'countryIso',
          'country_iso',
          'flag'
        ],
      ).isNotEmpty
          ? _profileValue(ownerProfile, [
              'countryName',
              'country_name',
              'country',
              'countryDisplayName',
              'country_display_name'
            ])
          : _roomInfoString([
              'ownerCountryName',
              'owner_country_name',
              'ownerCountryCode',
              'owner_country_code'
            ]);
      if (!context.mounted) return;

      final info = RoomInfo(
        name: _name,
        flag: ownerCountryName,
        id: _id,
        imageUrl: image,
        imageBadge:
            _roomInfoString(['imageBadge', 'image_badge'], 'غرفة مميزة'),
        likes: _roomInfoInt(
            ['likes', 'likeCount', 'like_count', 'trophies', 'trophyCount']),
        tribeName: _roomInfoString(['tribeName', 'tribe_name'], 'بدون قبيلة'),
        tribeOwner: _roomInfoString(['tribeOwner', 'tribe_owner']),
        tribeLogoUrl: _roomInfoString(
            ['tribe_logo', 'tribeLogo', 'tribeLogoUrl', 'tribe_logo_url']),
        level: _roomInfoInt(['level', 'roomLevel', 'room_level'], 1),
        experienceLevel:
            _roomInfoInt(['experienceLevel', 'experience_level'], 1),
        palaceStatus:
            _roomInfoString(['palaceStatus', 'palace_status'], 'غير مفعّل'),
        membersCount: _roomInfoInt(
                    ['membersCount', 'members_count', 'memberCount'], 0) >
                members.length
            ? _roomInfoInt(['membersCount', 'members_count', 'memberCount'], 0)
            : members.length,
        membersMax:
            _roomInfoInt(['membersMax', 'members_max', 'maxMembers'], 100),
        members: members,
        announcement: _roomInfoString(['announcement', 'description']),
        groupName:
            _roomInfoString(['groupName', 'group_name'], 'مجموعة الغرفة'),
        groupCount: _roomInfoInt(['groupCount', 'group_count']),
        groupDesc:
            _roomInfoString(['groupDesc', 'group_desc', 'groupDescription']),
        ownerAvatarUrl: ownerMember.avatarUrl,
        isRoomOwner: isCurrentUserRoomOwner ||
            room['isOwner'] == true ||
            room['is_owner'] == true ||
            room['isRoomOwner'] == true ||
            room['is_room_owner'] == true ||
            room['currentUserRole']?.toString().toLowerCase() == 'owner' ||
            room['current_user_role']?.toString().toLowerCase() == 'owner' ||
            room['myRole']?.toString().toLowerCase() == 'owner' ||
            room['my_role']?.toString().toLowerCase() == 'owner' ||
            ((room['ownerId'] ?? room['owner_id']) != null &&
                (room['currentUserId'] ?? room['current_user_id']) != null &&
                (room['ownerId'] ?? room['owner_id']).toString() ==
                    (room['currentUserId'] ?? room['current_user_id'])
                        .toString()),
      );

      await showRoomInfoSheet(
        context,
        info,
        onLevelTap: () => _openRoomLevelSheet(context, room),
        onUpgrade: () {
          Navigator.of(context).pop();
          final roomId = (room['id'] ?? '').toString().trim();
          if (roomId.isEmpty) {
            showCenteredNotification(
              context,
              const SnackBar(content: Text('تعذر تحديد رقم الغرفة للترقية')),
            );
            return;
          }
          Navigator.of(context).push(
            MaterialPageRoute<void>(
              builder: (_) => RoomUpgradePage(
                ownerName: ownerMember.name,
                ownerId: ownerMember.id,
                ownerAvatar: ownerMember.avatarUrl.startsWith('http')
                    ? NetworkImage(ownerMember.avatarUrl)
                    : null,
                currentLevel: (info.level - 1).clamp(0, 4).toInt(),
                onUpgrade: (levelIndex) async {
                  final upgrade = onUpgradeRoom;
                  if (upgrade == null) {
                    throw Exception('خدمة ترقية الغرفة غير متاحة');
                  }
                  try {
                    await upgrade(roomId, levelIndex + 1);
                    room['level'] = levelIndex + 1;
                    if (!context.mounted) return;
                    Navigator.of(context).pop();
                    showCenteredNotification(
                      context,
                      SnackBar(
                          content: Text(
                              'تمت ترقية الغرفة إلى ${kLevels[levelIndex].name}')),
                    );
                  } catch (error) {
                    if (context.mounted) {
                      final message =
                          error.toString().replaceFirst('Exception: ', '');
                      showCenteredNotification(
                        context,
                        SnackBar(content: Text(message)),
                      );
                    }
                  }
                },
              ),
            ),
          );
        },
        onFollow: () {
          Navigator.of(context).pop();
          final ownerId = ownerMember.id.trim();
          if (ownerId.isEmpty || accessToken.trim().isEmpty) {
            showCenteredNotification(context,
                const SnackBar(content: Text('تعذر فتح ملف صاحب الغرفة')));
            return;
          }
          Navigator.of(context).push(MaterialPageRoute<void>(
            builder: (_) => PublicProfilePage(
              name: ownerMember.name,
              userId: ownerId,
              accessToken: accessToken,
              photoUrl: ownerMember.avatarUrl,
            ),
          ));
        },
        onJoin: () {
          Navigator.of(context).pop();
          showCenteredNotification(
              context,
              const SnackBar(
                  content: Text('لا توجد مجموعة مرتبطة بهذه الغرفة حاليًا')));
        },
        onSettings: () {
          Navigator.of(context).pop();
          final roomId = (room['id'] ?? room['roomId'] ?? room['room_id'] ?? '')
              .toString()
              .trim();
          if (roomId.isEmpty ||
              accessToken.trim().isEmpty ||
              !info.isRoomOwner) {
            showCenteredNotification(
              context,
              const SnackBar(
                  content: Text(
                      'تعذر فتح إعدادات الغرفة: تحقق من صلاحية المالك واتصال الحساب')),
            );
            return;
          }
          Navigator.of(context)
              .push(
                MaterialPageRoute<void>(
                  builder: (_) => RoomSettingsPage(
                    c: RoomSettingsController(
                      api: MyWorkersApi(
                          roomId: roomId, accessToken: accessToken),
                    ),
                    onCoverChanged: onRoomCoverChanged,
                  ),
                ),
              )
              .then((_) => onRoomSettingsChanged?.call());
        },
        onInvite: () {
          Navigator.of(context).pop();
          final roomName =
              (room['name'] ?? room['roomName'] ?? 'غرفة صوتية').toString();
          final roomCode = _roomInfoString(['roomCode', 'room_code', 'code']);
          final inviteText = roomCode.isEmpty
              ? 'تعال إلى غرفة $roomName على Happy Live'
              : 'تعال إلى غرفة $roomName على Happy Live\nرمز الغرفة: $roomCode';
          unawaited(
              Share.share(inviteText, subject: 'دعوة إلى غرفة $roomName'));
        },
        accessToken: accessToken,
      );
    } finally {
      VoiceRoomDesignPreview._openingRoomInfo.remove(roomKey);
    }
  }

  /// The TGParty header (room_header.dart + owner_room.dart): the
  /// 165x50 room capsule at the start — room picture 40 with the room
  /// level badge on its corner, the name, and `ID: <owner code>` with
  /// a working copy button — and the pictured share/exit buttons at
  /// the end, dropped 10px. Tapping the capsule opens room info.
  /// «نبذة عن الغرفة» of the reference picture: title and text at
  /// the right above the messages, the blue megaphone circle beside
  /// them, and the dark A circle above it. Tapping opens room info.
  Widget _roomIntroBlock(BuildContext context) {
    final description =
        _roomInfoString(['description', 'room_description']).trim();
    if (description.isEmpty) return const SizedBox.shrink();
    return Align(
      alignment: Alignment.centerRight,
      child: SizedBox(
        width: MediaQuery.sizeOf(context).width * 0.70,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.end,
          children: [
            InkWell(
              onTap: () => _openRoomInfo(context),
              customBorder: const CircleBorder(),
              child: Container(
                width: 40,
                height: 40,
                alignment: Alignment.center,
                decoration: const BoxDecoration(
                  color: Color(0xFF101018),
                  shape: BoxShape.circle,
                ),
                child: const Text('A',
                    style: TextStyle(
                        color: Color(0xFF2EE6A8),
                        fontSize: 20,
                        fontWeight: FontWeight.w800)),
              ),
            ),
            const SizedBox(height: 4),
            InkWell(
              onTap: () => _openRoomInfo(context),
              child: Container(
                padding: const EdgeInsets.fromLTRB(10, 6, 8, 6),
                decoration: BoxDecoration(
                  color: Colors.white.withValues(alpha: 0.16),
                  borderRadius: BorderRadius.circular(8),
                ),
                child: Row(
                  textDirection: TextDirection.rtl,
                  crossAxisAlignment: CrossAxisAlignment.center,
                  children: [
                    Container(
                      width: 38,
                      height: 38,
                      alignment: Alignment.center,
                      decoration: const BoxDecoration(
                        color: Color(0xFF1597D6),
                        shape: BoxShape.circle,
                      ),
                      child: Image.asset(
                        'assets/tgparty/rooms/roomIntroMessageIcon.png',
                        width: 24,
                        height: 24,
                        fit: BoxFit.contain,
                      ),
                    ),
                    const SizedBox(width: 8),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          const Text('نبذة عن الغرفة',
                              style: TextStyle(
                                  color: Colors.white,
                                  fontSize: 12,
                                  fontWeight: FontWeight.w600)),
                          Text(description,
                              maxLines: 2,
                              overflow: TextOverflow.ellipsis,
                              style: const TextStyle(
                                  color: Colors.white, fontSize: 12)),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
            ),
            const SizedBox(height: 4),
          ],
        ),
      ),
    );
  }

  Widget _header(BuildContext context) {
    final avatar = _coverUrl.startsWith('https://')
        ? _coverUrl
        : (ownerAvatarUrl.trim().isNotEmpty
            ? ownerAvatarUrl.trim()
            : (room['ownerAvatar'] ?? room['ownerAvatarUrl'] ?? '')
                .toString()
                .trim());
    return Padding(
      padding: const EdgeInsetsDirectional.fromSTEB(8, 8, 8, 0),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          InkWell(
            onTap: () => _openRoomInfo(context),
            borderRadius: BorderRadius.circular(25),
            child: SizedBox(
              width: 190,
              height: 54,
              child: Row(children: [
                Stack(
                  clipBehavior: Clip.none,
                  children: [
                    Container(
                      width: 48,
                      height: 48,
                      decoration: BoxDecoration(
                        borderRadius: BorderRadius.circular(9),
                        border: Border.all(
                            color: Colors.white.withValues(alpha: 0.4)),
                      ),
                      clipBehavior: Clip.antiAlias,
                      child: avatar.startsWith('https://')
                          ? HappyNetworkImage(avatar, fit: BoxFit.cover)
                          : const ColoredBox(color: Colors.white12),
                    ),
                    if (_levelBadgeUrl.startsWith('https://'))
                      PositionedDirectional(
                        end: -4,
                        bottom: -4,
                        child: ClipOval(
                          child: HappyNetworkImage(_levelBadgeUrl,
                              width: 20, height: 20, fit: BoxFit.cover),
                        ),
                      ),
                  ],
                ),
                const SizedBox(width: 6),
                Expanded(
                  child: Column(
                    mainAxisAlignment: MainAxisAlignment.center,
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(mainAxisSize: MainAxisSize.min, children: [
                        if (_roomLocked) ...[
                          const RoomPictureIcon('lock_room_icon', size: 14),
                          const SizedBox(width: 2),
                        ],
                        Flexible(
                          child: ConstrainedBox(
                            constraints: const BoxConstraints(maxWidth: 120),
                            child: Text(_name,
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: const TextStyle(
                                    color: Colors.white,
                                    fontSize: 15,
                                    fontWeight: FontWeight.w600,
                                    shadows: [
                                      Shadow(
                                          color: Color(0xB3000000),
                                          blurRadius: 3)
                                    ])),
                          ),
                        ),
                      ]),
                      Row(mainAxisSize: MainAxisSize.min, children: [
                        Flexible(
                          child: Text('ID: $_ownerCode',
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: const TextStyle(
                                  color: Colors.white, fontSize: 12)),
                        ),
                        const SizedBox(width: 2),
                        InkWell(
                          onTap: _ownerCode.isEmpty
                              ? null
                              : () {
                                  Clipboard.setData(
                                      ClipboardData(text: _ownerCode));
                                  showCenteredNotification(
                                      context,
                                      const SnackBar(
                                          content: Text('تم النسخ')));
                                },
                          customBorder: const CircleBorder(),
                          child: const Padding(
                            padding: EdgeInsets.all(2),
                            child: CustomPaint(
                                size: Size(14, 14),
                                painter: _CopyIconPainter()),
                          ),
                        ),
                      ]),
                    ],
                  ),
                ),
              ]),
            ),
          ),
          const Spacer(),
          Padding(
            padding: const EdgeInsets.only(top: 4),
            child: Row(mainAxisSize: MainAxisSize.min, children: [
              InkWell(
                onTap: () {
                  final inviteText =
                      'تعال إلى غرفة $_name على Happy Live\nID: $_ownerCode';
                  unawaited(
                      Share.share(inviteText, subject: 'دعوة إلى غرفة $_name'));
                },
                customBorder: const CircleBorder(),
                child: const Padding(
                  padding: EdgeInsets.all(6),
                  child: RoomPictureIcon('share', size: 20),
                ),
              ),
              const SizedBox(width: 12),
              InkWell(
                onTap: () => _showSaveLeaveDialog(context),
                customBorder: const CircleBorder(),
                child: Container(
                  width: 34,
                  height: 34,
                  alignment: Alignment.center,
                  decoration: BoxDecoration(
                    color: Colors.black.withValues(alpha: 0.45),
                    shape: BoxShape.circle,
                  ),
                  child: const Icon(Icons.close,
                      color: Colors.white, size: 20),
                ),
              ),
            ]),
          ),
        ],
      ),
    );
  }

  /// The header's second row (room_header.dart): the rank cup capsule
  /// at the start, the visitors strip at the end, and the room intro
  /// bubble hanging above the cup for its first ten seconds.
  Widget _subHeader(BuildContext context) {
    return Padding(
      padding: const EdgeInsetsDirectional.fromSTEB(12, 12, 12, 0),
      child: Stack(
        clipBehavior: Clip.none,
        children: [
          Row(
            children: [
              _roomRankCapsule(context),
              const Spacer(),
              _visitorsStrip(context),
            ],
          ),
        ],
      ),
    );
  }

  /// RankWidget (rank_room/rank_widget.dart): black 25% capsule,
  /// radius 16, the reward cup picture and the room's giftPrice
  /// shortened the way the picture shows it (455.7k); tapping opens
  /// the room rank (the contributors sheet).
  Widget _roomRankCapsule(BuildContext context) {
    final raw = room['giftPrice'] ?? room['gift_price'];
    final value = raw is num
        ? raw.toDouble()
        : double.tryParse((raw ?? '').toString()) ?? 0;
    final label = _compactRoomNumber(value);
    return InkWell(
      onTap: () {
        final roomId = _roomInfoString(['id', 'roomId', 'room_id']).trim();
        if (roomId.isEmpty || accessToken.trim().isEmpty) {
          showCenteredNotification(
            context,
            const SnackBar(
                content: Text(
                    'تعذر فتح تصنيف المساهمين: بيانات الغرفة أو الدخول غير مكتملة')),
          );
          return;
        }
        openContribSheet(context, roomId, accessToken: accessToken);
      },
      borderRadius: BorderRadius.circular(16),
      child: Container(
        padding: const EdgeInsets.symmetric(vertical: 4, horizontal: 8),
        decoration: BoxDecoration(
          color: Colors.black.withValues(alpha: 0.25),
          borderRadius: BorderRadius.circular(16),
        ),
        child: Row(mainAxisSize: MainAxisSize.min, children: [
          const RoomPictureIcon('family_detail_reward_cup_ic', size: 18),
          const SizedBox(width: 4),
          Text(label,
              style: const TextStyle(
                  color: Colors.white,
                  fontSize: 13,
                  fontWeight: FontWeight.w600)),
        ]),
      ),
    );
  }

  /// NumberOfVisitor (number_visitor.dart): at most six faces (five
  /// past six), a gold +N badge past seven, the count beside the
  /// faces up to seven; tapping opens the visitors sheet, tapping a
  /// face opens that member's card.
  Widget _visitorsStrip(BuildContext context) {
    final count = audienceCount;
    final shown = count == 6
        ? 6
        : count > 6
            ? 5
            : count;
    final faces = shown < audienceUsers.length ? shown : audienceUsers.length;
    final size = count == 6 ? 29.0 : 30.0;
    return InkWell(
      onTap: () => _showVisitorsSheet(context),
      customBorder: const StadiumBorder(),
      child: Row(mainAxisSize: MainAxisSize.min, children: [
        if (count > 7)
          Container(
            padding: const EdgeInsets.symmetric(vertical: 5, horizontal: 6),
            decoration: BoxDecoration(
              color: const Color(0xFFD4A017),
              borderRadius: BorderRadius.circular(40),
            ),
            child: Text('+${count - 6}',
                style: const TextStyle(color: Colors.white, fontSize: 12)),
          ),
        Row(mainAxisSize: MainAxisSize.min, children: [
          for (var i = 0; i < faces; i++)
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 3),
              child: InkWell(
                customBorder: const CircleBorder(),
                onTap: () => _showUserProfile(context, audienceUsers[i]),
                child: Stack(
                  clipBehavior: Clip.none,
                  alignment: Alignment.center,
                  children: [
                    HappyNetworkAvatar(
                      url: (audienceUsers[i]['avatarUrl'] ??
                              audienceUsers[i]['avatar'] ??
                              audienceUsers[i]['photoUrl'] ??
                              '')
                          .toString(),
                      size: size,
                      backgroundColor: Colors.white24,
                      fallback: const SizedBox.shrink(),
                    ),
                    if ((audienceUsers[i]['frameUrl'] ?? '')
                        .toString()
                        .startsWith('https://'))
                      IgnorePointer(
                        child: HappyNetworkImage(
                          audienceUsers[i]['frameUrl'].toString(),
                          width: size * 1.733,
                          height: size * 1.733,
                          fit: BoxFit.contain,
                        ),
                      ),
                  ],
                ),
              ),
            ),
        ]),
        if (count <= 7)
          Text('$count',
              style: const TextStyle(
                  color: Colors.white,
                  fontSize: 15,
                  fontWeight: FontWeight.w600)),
      ]),
    );
  }

  /// The TGParty seat grid: the mode's rows in code order, each row
  /// centred, and anyone seated above the mode's count (a legacy m24
  /// room drawn as m22, say) in an overflow row under the grid.
  Widget _seats(BuildContext context) {
    final layout = micLayoutById(_micLayoutId);
    final store = context.watch<SeatStateStore>();
    final overflow = <int>[
      for (final seat in store.seats.values)
        if (seat.seatNumber > layout.count && seat.occupied) seat.seatNumber,
    ]..sort();
    return LayoutBuilder(builder: (context, constraints) {
      final cols = layout.maxCols;
      final cellWidth = (constraints.maxWidth - 24) / cols;
      final diameter = (cellWidth * 0.72).clamp(34.0, 56.0).toDouble();
      return Padding(
        padding: const EdgeInsets.symmetric(horizontal: 12),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            for (final row in layout.rows)
              Row(
                mainAxisAlignment: MainAxisAlignment.center,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  for (final slot in row)
                    SizedBox(
                      width: cellWidth,
                      child: slot == null
                          ? const SizedBox.shrink()
                          : _seatCell(
                              context,
                              layout.seatNumber(slot),
                              diameter: slot.big ? diameter + 16 : diameter,
                              star: layout.isStar,
                            ),
                    ),
                ],
              ),
            if (overflow.isNotEmpty)
              SingleChildScrollView(
                scrollDirection: Axis.horizontal,
                physics: const BouncingScrollPhysics(),
                child: Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    for (final number in overflow)
                      SizedBox(
                        width: cellWidth,
                        child: _seatCell(context, number,
                            diameter: diameter, star: layout.isStar),
                      ),
                  ],
                ),
              ),
          ],
        ),
      );
    });
  }

  /// One TGParty seat (empty_seat_widget / locked_seat_widget /
  /// seat_avatar_widget): empty is a white-40% circle with the seat
  /// picture at white 50% and its number under it («Host» for seat
  /// 1); occupied is the face with its worn frame at 1.733x, the
  /// name in a black-45% capsule with the drawn role mark, the
  /// level/charm badge under the name, a red mute disc and a green
  /// speaking glow (gold rings in Star).
  Widget _seatCell(
    BuildContext context,
    int number, {
    required double diameter,
    bool star = false,
  }) {
    return Selector<SeatStateStore, SeatState>(
      selector: (context, store) =>
          store.seats[number] ?? SeatState.empty(number),
      builder: (context, seatState, _) {
        final occupied = seatState.occupied;
        final locked = seatState.isLocked;
        final muted = seatState.isMuted;
        final speakerUid = seatState.uid ?? int.tryParse(seatState.userCode);
        final voiceLevel =
            speakerUid == null ? 0.0 : (speakerLevels[speakerUid] ?? 0.0);
        final speaking = occupied &&
            !muted &&
            voiceLevel >=
                (Theme.of(context).platform == TargetPlatform.android
                    ? 0.02
                    : 0.6);
        final chairUrl =
            micChairStyleUrl.startsWith('https://') ? micChairStyleUrl : '';
        final lockUrl =
            micLockStyleUrl.startsWith('https://') ? micLockStyleUrl : '';
        final frameUrl = seatState.frameUrl.startsWith('https://') &&
                !seatState.frameUrl.toLowerCase().contains('.svga')
            ? seatState.frameUrl
            : '';
        final nameFont = (diameter * 0.22).clamp(10.0, 13.0).toDouble();

        Widget circle;
        if (occupied) {
          circle = Container(
            width: diameter,
            height: diameter,
            decoration: const BoxDecoration(
              shape: BoxShape.circle,
              color: Color(0xFF3A2B5C),
            ),
            clipBehavior: Clip.antiAlias,
            child: seatState.avatarUrl.startsWith('https://')
                ? HappyNetworkImage(seatState.avatarUrl, fit: BoxFit.cover)
                : Center(
                    child: Text(
                      seatState.name.trim().isEmpty
                          ? ''
                          : seatState.name.trim().characters.first,
                      style: TextStyle(
                          color: Colors.white,
                          fontSize: diameter * 0.4,
                          fontWeight: FontWeight.w600),
                    ),
                  ),
          );
        } else if (locked && lockUrl.isNotEmpty) {
          circle = ClipOval(
            child: HappyNetworkImage(lockUrl,
                width: diameter, height: diameter, fit: BoxFit.cover),
          );
        } else if (locked) {
          circle = Stack(alignment: Alignment.center, children: [
            Image.asset('assets/tgparty/rooms/seat_disc.png',
                width: diameter, height: diameter, fit: BoxFit.contain),
            Image.asset('assets/tgparty/rooms/lock_seat.png',
                width: diameter * 0.45,
                height: diameter * 0.45,
                fit: BoxFit.contain),
          ]);
        } else if (chairUrl.isNotEmpty) {
          // A bought seat picture fills the circle, cover, untinted.
          circle = ClipOval(
            child: HappyNetworkImage(chairUrl,
                width: diameter, height: diameter, fit: BoxFit.cover),
          );
        } else {
          // The reference picture's empty seat: the pink heart couch
          // on its dark-red disc, drawn from the picture itself.
          circle = Image.asset('assets/tgparty/rooms/seat_disc.png',
              width: diameter, height: diameter, fit: BoxFit.contain);
        }

        final badge = _seatBadge(seatState);
        return GestureDetector(
          behavior: HitTestBehavior.opaque,
          onTap: occupied
              ? () => _showUserProfile(context, _seatUserMap(seatState))
              : canModerateUsers
                  ? () => _showEmptySeatActions(context, number)
                  : (number == 1 && !isCurrentUserRoomOwner)
                      ? null
                      : (!isChangingSeat && !seatState.isPending && !locked
                          ? () => onTapSeat(number)
                          : null),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              SizedBox(
                width: diameter,
                height: diameter,
                child: Stack(
                  clipBehavior: Clip.none,
                  alignment: Alignment.center,
                  children: [
                    if (speaking) _SpeakingGlow(diameter: diameter, star: star),
                    circle,
                    if (frameUrl.isNotEmpty)
                      IgnorePointer(
                        child: HappyNetworkImage(
                          frameUrl,
                          width: diameter * 1.733,
                          height: diameter * 1.733,
                          fit: BoxFit.contain,
                        ),
                      ),
                    if (occupied && muted)
                      Positioned(
                        right: -2,
                        bottom: -2,
                        child: _muteDisc(diameter),
                      ),
                    if (star && occupied && !muted)
                      Positioned(
                        left: -2,
                        bottom: -2,
                        child: _micDisc(diameter, muted: false),
                      ),
                  ],
                ),
              ),
              if (number == 2 && !occupied)
                Container(
                  width: diameter * 0.95,
                  height: 7,
                  margin: const EdgeInsets.only(top: 1),
                  decoration: BoxDecoration(
                    gradient: const LinearGradient(colors: [
                      Color(0xFF8A5A12),
                      Color(0xFFF6C453),
                      Color(0xFF8A5A12),
                    ]),
                    borderRadius: BorderRadius.circular(999),
                  ),
                ),
              const SizedBox(height: 4),
              if (occupied)
                Container(
                  constraints: const BoxConstraints(maxWidth: 84),
                  padding:
                      const EdgeInsets.symmetric(horizontal: 6, vertical: 1),
                  decoration: BoxDecoration(
                    color: Colors.black.withValues(alpha: 0.45),
                    borderRadius: BorderRadius.circular(999),
                  ),
                  child: Row(mainAxisSize: MainAxisSize.min, children: [
                    Flexible(
                      child: Text(
                        seatState.name.trim().isEmpty
                            ? 'مستخدم'
                            : seatState.name.trim(),
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: TextStyle(
                          color: Colors.white,
                          fontSize: nameFont,
                          fontWeight: FontWeight.w600,
                          height: 1.15,
                          shadows: const [
                            Shadow(color: Color(0xE6000000), blurRadius: 1),
                            Shadow(color: Color(0xB3000000), blurRadius: 4),
                          ],
                        ),
                      ),
                    ),
                    if (seatState.isRoomOwner || seatState.isRoomModerator) ...[
                      const SizedBox(width: 3),
                      _SeatRoleMark(
                        isOwner: seatState.isRoomOwner,
                        size: (nameFont + 3).clamp(12.0, 14.0).toDouble(),
                      ),
                    ],
                  ]),
                )
              else
                Text(
                  number == 1
                      ? 'Host'
                      : star
                          ? 'No.$number'
                          : '$number',
                  maxLines: 1,
                  style: TextStyle(
                    color: Colors.white,
                    fontSize: nameFont,
                    fontWeight: star ? FontWeight.w600 : FontWeight.w400,
                    shadows: const [
                      Shadow(
                          color: Color(0xB3000000),
                          blurRadius: 2,
                          offset: Offset(0, 1)),
                    ],
                  ),
                ),
              if (badge != null) ...[
                const SizedBox(height: 3),
                badge,
              ] else
                const SizedBox(height: 6),
            ],
          ),
        );
      },
    );
  }

  /// The level/charm badge under a seat name: the badge picture when
  /// the contract carries one, else the party charm capsule (black
  /// 42%, pink heart, the charm level), else a plain wealth level.
  Widget? _seatBadge(SeatState seat) {
    if (!seat.occupied) return null;
    final badgeUrl = seat.charmBadgeUrl.startsWith('https://')
        ? seat.charmBadgeUrl
        : seat.wealthBadgeUrl.startsWith('https://')
            ? seat.wealthBadgeUrl
            : '';
    if (badgeUrl.isNotEmpty) {
      return HappyNetworkImage(badgeUrl, height: 16, fit: BoxFit.contain);
    }
    if (seat.charmLevel != null) {
      return Container(
        padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 1),
        decoration: BoxDecoration(
          color: Colors.black.withValues(alpha: 0.42),
          borderRadius: BorderRadius.circular(999),
        ),
        child: Row(mainAxisSize: MainAxisSize.min, children: [
          const CustomPaint(
              size: Size(11, 11), painter: _HeartPainter(Color(0xFFFC79AD))),
          const SizedBox(width: 3),
          Text('${seat.charmLevel}',
              style: const TextStyle(color: Colors.white, fontSize: 11)),
        ]),
      );
    }
    if (seat.wealthLevel != null) {
      return Container(
        padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 1),
        decoration: BoxDecoration(
          color: Colors.black.withValues(alpha: 0.42),
          borderRadius: BorderRadius.circular(999),
        ),
        child: Text('Lv.${seat.wealthLevel}',
            style: const TextStyle(color: Colors.white, fontSize: 11)),
      );
    }
    return null;
  }

  Widget _muteDisc(double diameter) {
    final size = (diameter * 0.36).clamp(14.0, 22.0).toDouble();
    return Container(
      width: size,
      height: size,
      decoration: BoxDecoration(
        color: const Color(0xFFD93025),
        shape: BoxShape.circle,
        border:
            Border.all(color: Colors.black.withValues(alpha: 0.6), width: 1.5),
        boxShadow: [
          BoxShadow(color: Colors.black.withValues(alpha: 0.2), blurRadius: 3),
        ],
      ),
      alignment: Alignment.center,
      child: CustomPaint(
        size: Size(size * 0.6, size * 0.6),
        painter: const _MicOffPainter(Colors.white),
      ),
    );
  }

  Widget _micDisc(double diameter, {required bool muted}) {
    final size = (diameter * 0.35).clamp(14.0, 20.0).toDouble();
    return Container(
      width: size,
      height: size,
      decoration: BoxDecoration(
        color: muted ? const Color(0xFFF2921A) : const Color(0xFF35C96B),
        shape: BoxShape.circle,
        border:
            Border.all(color: Colors.black.withValues(alpha: 0.6), width: 1.5),
      ),
      alignment: Alignment.center,
      child: CustomPaint(
        size: Size(size * 0.6, size * 0.6),
        painter: _MicOffPainter(Colors.white, slashed: muted),
      ),
    );
  }

  Map<String, dynamic> _seatUserMap(SeatState seat) {
    final map = <String, dynamic>{...?_seatAt(seat.seatNumber)};
    seat.toMap().forEach((key, value) {
      if (value != null && value.toString().trim().isNotEmpty) {
        map[key] = value;
      }
    });
    map['seatNumber'] = seat.seatNumber;
    return map;
  }

  /// The TGParty seat options sheet: white sheet, radius 20, handle
  /// 40x4, centred text options split by hairlines, cancel last.
  void _showEmptySeatActions(
    BuildContext context,
    int seatNumber, {
    Map<String, dynamic>? seatOverride,
  }) {
    final seat = seatOverride ?? _seatAt(seatNumber) ?? <String, dynamic>{};
    final userId = (seat['userId'] ?? '').toString();
    final occupied = userId.isNotEmpty;
    final isLocked = seat['isLocked'] == true || seat['locked'] == true;
    final isMuted = seat['isMuted'] == true;

    showModalBottomSheet<void>(
      context: context,
      backgroundColor: Colors.transparent,
      barrierColor: Colors.black.withValues(alpha: 0.45),
      isScrollControlled: true,
      enableDrag: true,
      builder: (sheetContext) {
        Widget option(String label, VoidCallback onTap) => InkWell(
              onTap: onTap,
              child: Padding(
                padding: const EdgeInsets.symmetric(vertical: 15),
                child: Text(label,
                    textAlign: TextAlign.center,
                    style:
                        const TextStyle(fontSize: 15, color: Colors.black87)),
              ),
            );
        Future<void> run(String action) async {
          Navigator.of(sheetContext).pop();
          await onModerateSeat?.call(seatNumber, action);
        }

        return Directionality(
          textDirection: TextDirection.rtl,
          child: Container(
            width: double.infinity,
            padding: EdgeInsets.fromLTRB(
                16, 10, 16, MediaQuery.paddingOf(sheetContext).bottom + 8),
            decoration: const BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
            ),
            child: Column(mainAxisSize: MainAxisSize.min, children: [
              Container(
                width: 40,
                height: 4,
                decoration: BoxDecoration(
                  color: Colors.black26,
                  borderRadius: BorderRadius.circular(2),
                ),
              ),
              const SizedBox(height: 8),
              if (occupied) ...[
                Padding(
                  padding: const EdgeInsets.symmetric(vertical: 8),
                  child: Row(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      HappyNetworkAvatar(
                        url: (seat['avatarUrl'] ?? seat['avatar'] ?? '')
                            .toString(),
                        size: 40,
                        backgroundColor: const Color(0xFFD9D9E3),
                        fallback: const SizedBox.shrink(),
                      ),
                      const SizedBox(width: 10),
                      Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          Text((seat['name'] ?? 'مستخدم').toString(),
                              style: const TextStyle(
                                  fontSize: 15,
                                  fontWeight: FontWeight.w600,
                                  color: Colors.black)),
                          Text('ID: ${seat['userCode'] ?? ''}',
                              style: const TextStyle(
                                  fontSize: 12, color: Colors.black54)),
                        ],
                      ),
                    ],
                  ),
                ),
                const Divider(height: 0.5),
                option('عرض التفاصيل', () {
                  Navigator.of(sheetContext).pop();
                  _showUserProfile(context, seat);
                }),
                const Divider(height: 0.5),
              ] else ...[
                if (canModerateUsers && onInviteToSeat != null) ...[
                  option('دعوة إلى المايك', () {
                    Navigator.of(sheetContext).pop();
                    _showInviteToSeatDialog(context, seatNumber);
                  }),
                  const Divider(height: 0.5),
                ],
                option('صعود إلى المايك', () {
                  Navigator.of(sheetContext).pop();
                  onTapSeat(seatNumber);
                }),
                const Divider(height: 0.5),
              ],
              if (canModerateUsers) ...[
                option(isLocked ? 'فتح المقعد' : 'قفل المقعد',
                    () => run('toggle_seat_lock')),
                const Divider(height: 0.5),
                option(isMuted ? 'إلغاء كتم المقعد' : 'كتم المقعد',
                    () => run('toggle_seat_mute')),
                const Divider(height: 0.5),
              ],
              option('إلغاء', () => Navigator.of(sheetContext).pop()),
            ]),
          ),
        );
      },
    );
  }

  void _showInviteToSeatDialog(BuildContext context, int seatNumber) {
    final candidates = audienceUsers
        .where((user) =>
            (user['userId'] ?? user['id'] ?? '').toString().trim().isNotEmpty)
        .toList();
    if (candidates.isEmpty) {
      showCenteredNotification(context,
          const SnackBar(content: Text('لا يوجد مستمعون متاحون لدعوتهم الآن')));
      return;
    }
    showModalBottomSheet<void>(
      context: context,
      backgroundColor: Colors.transparent,
      isScrollControlled: true,
      builder: (sheetContext) => Directionality(
        textDirection: TextDirection.rtl,
        child: Container(
          height: MediaQuery.of(sheetContext).size.height * .58,
          padding: EdgeInsets.fromLTRB(
              14, 14, 14, MediaQuery.of(sheetContext).padding.bottom + 10),
          decoration: BoxDecoration(
            color: const Color(0xFFF2F2F5),
            borderRadius: const BorderRadius.vertical(top: Radius.circular(26)),
          ),
          child: Column(
            children: [
              Container(
                  width: 42,
                  height: 4,
                  decoration: BoxDecoration(
                      color: Colors.black26,
                      borderRadius: BorderRadius.circular(2))),
              const SizedBox(height: 14),
              const Text('اختر مستمعًا لدعوته إلى المايك',
                  style: TextStyle(
                      color: Colors.black,
                      fontSize: 16,
                      fontWeight: FontWeight.w600)),
              const SizedBox(height: 12),
              Expanded(
                child: ListView.separated(
                  itemCount: candidates.length,
                  separatorBuilder: (_, __) =>
                      const Divider(color: Colors.black12, height: 0.5),
                  itemBuilder: (_, index) {
                    final user = candidates[index];
                    final userName = (user['name'] ?? 'مستخدم').toString();
                    final avatar =
                        (user['avatarUrl'] ?? user['avatar'] ?? '').toString();
                    return ListTile(
                      contentPadding: const EdgeInsets.symmetric(
                          horizontal: 4, vertical: 2),
                      leading: HappyNetworkAvatar(
                        url: avatar,
                        size: 42,
                        backgroundColor: const Color(0xFFD9D9E3),
                        fallback: const SizedBox.shrink(),
                      ),
                      title: Text(userName,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(
                              color: Colors.black,
                              fontWeight: FontWeight.w600)),
                      subtitle: Text('دعوة إلى المايك رقم $seatNumber',
                          style: const TextStyle(
                              color: Colors.black54, fontSize: 11)),
                      trailing: const RoomPictureIcon('basic_tool', size: 22),
                      onTap: () async {
                        Navigator.of(sheetContext).pop();
                        final sent =
                            await onInviteToSeat?.call(seatNumber, user) ??
                                false;
                        if (!sent && context.mounted) {
                          showCenteredNotification(
                              context,
                              const SnackBar(
                                  content: Text(
                                      'تعذر إرسال الدعوة، تحقق من اتصال الغرفة')));
                        }
                      },
                    );
                  },
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  void _showUserProfile(BuildContext context, Map<String, dynamic> user) {
    showModalBottomSheet<void>(
      context: context,
      backgroundColor: Colors.transparent,
      barrierColor: Colors.black.withValues(alpha: .55),
      isScrollControlled: true,
      useRootNavigator: true,
      enableDrag: true,
      builder: (sheetContext) => UserInfoBottomSheet(
        user: user,
        isMe: user['isMe'] == true,
        canModerate: canModerateUsers &&
            user['isMe'] != true &&
            user['isRoomOwner'] != true &&
            user['isRoomModerator'] != true,
        selfMicMuted:
            user['isMe'] == true ? selfMicMuted : user['isMuted'] == true,
        onToggleSelfMic: onToggleSelfMic,
        onModerateUser: onModerateUser,
        accessToken: accessToken,
        onSendGift: onSendUserGift,
        isOnSeat:
            user['seatNumber'] != null || (user['isMe'] == true && isOnSeat),
        canAssignModerator: isCurrentUserRoomOwner &&
            user['isMe'] != true &&
            user['isRoomOwner'] != true,
        onMention: (name) {
          final mention = '@$name ';
          final text = chatController.text;
          chatController.value = TextEditingValue(
            text: text.isEmpty || text.endsWith(' ')
                ? '$text$mention'
                : '$text $mention',
            selection: TextSelection.collapsed(
                offset: (text.isEmpty || text.endsWith(' ')
                        ? '$text$mention'
                        : '$text $mention')
                    .length),
          );
          _openChatComposer(context);
        },
      ),
    );
  }

  void _showSaveLeaveDialog(BuildContext context) {
    ExitMenuOverlay.show(
      context,
      onLeave: () => onCloseRoom?.call(),
      onMinimize: _minimize,
      accessToken: accessToken,
      currentRoomId: '${room['id'] ?? ''}',
    );
  }

  void _openChatComposer(BuildContext context) {
    showGeneralDialog<void>(
      context: context,
      barrierDismissible: true,
      barrierLabel: 'إغلاق الدردشة',
      barrierColor: Colors.black.withValues(alpha: .48),
      transitionDuration: const Duration(milliseconds: 220),
      pageBuilder: (dialogContext, animation, secondaryAnimation) {
        WidgetsBinding.instance.addPostFrameCallback((_) {
          if (dialogContext.mounted) chatFocusNode.requestFocus();
        });
        return Directionality(
          textDirection: TextDirection.rtl,
          child: Material(
            type: MaterialType.transparency,
            child: Stack(
              children: [
                // تبقى رسائل الغرفة الحقيقية ظاهرة خلف طبقة التعتيم.
                Positioned(
                  left: 0,
                  right: 0,
                  bottom: 0,
                  child: SafeArea(
                    top: false,
                    child: Material(
                      color: Colors.black.withValues(alpha: 0.85),
                      child: Padding(
                        padding: EdgeInsets.fromLTRB(
                          10,
                          9,
                          10,
                          MediaQuery.of(dialogContext).viewInsets.bottom + 9,
                        ),
                        child: Row(
                          children: [
                            IconButton(
                              tooltip: 'إرسال صورة',
                              onPressed: onPickChatImage == null
                                  ? null
                                  : () => unawaited(onPickChatImage!()),
                              icon: Image.asset(
                                  'assets/tgparty/rooms/chat_icon.webp',
                                  width: 27,
                                  height: 27,
                                  fit: BoxFit.contain),
                            ),
                            Expanded(
                              child: Container(
                                constraints:
                                    const BoxConstraints(minHeight: 52),
                                padding:
                                    const EdgeInsets.symmetric(horizontal: 8),
                                decoration: BoxDecoration(
                                  color: Colors.white.withValues(alpha: .08),
                                  borderRadius: BorderRadius.circular(22),
                                ),
                                child: Row(
                                  children: [
                                    Expanded(
                                      child: TextField(
                                        controller: chatController,
                                        focusNode: chatFocusNode,
                                        minLines: 1,
                                        maxLines: 4,
                                        maxLength: 100,
                                        inputFormatters: [
                                          LengthLimitingTextInputFormatter(100),
                                        ],
                                        textDirection: TextDirection.rtl,
                                        textInputAction: TextInputAction.send,
                                        onSubmitted: (_) => onSendChat(),
                                        style: const TextStyle(
                                          color: Colors.white,
                                          fontSize: 16,
                                        ),
                                        decoration: const InputDecoration(
                                          counterText: '',
                                          hintText: 'قل شيئًا',
                                          hintStyle: TextStyle(
                                            color: Colors.white38,
                                            fontSize: 16,
                                          ),
                                          border: InputBorder.none,
                                        ),
                                      ),
                                    ),
                                    IconButton(
                                      tooltip: 'الرموز التعبيرية',
                                      onPressed: () =>
                                          _showRoomEmojiPicker(dialogContext),
                                      icon: const CustomPaint(
                                        size: Size(25, 25),
                                        painter: _EmojiFacePainter(),
                                      ),
                                    ),
                                  ],
                                ),
                              ),
                            ),
                            const SizedBox(width: 8),
                            AnimatedBuilder(
                              animation: chatController,
                              builder: (context, child) {
                                final enabled =
                                    chatController.text.trim().isNotEmpty;
                                return GestureDetector(
                                  onTap: enabled ? onSendChat : null,
                                  child: Container(
                                    width: 54,
                                    height: 50,
                                    decoration: BoxDecoration(
                                      color: enabled
                                          ? Colors.white
                                          : Colors.white.withValues(alpha: .08),
                                      borderRadius: BorderRadius.circular(25),
                                    ),
                                    child: Center(
                                      child: Transform.rotate(
                                        angle: 3.14159,
                                        child: CustomPaint(
                                          size: const Size(22, 22),
                                          painter: _SendArrowPainter(enabled
                                              ? Colors.black
                                              : Colors.white30),
                                        ),
                                      ),
                                    ),
                                  ),
                                );
                              },
                            ),
                          ],
                        ),
                      ),
                    ),
                  ),
                ),
              ],
            ),
          ),
        );
      },
      transitionBuilder: (context, animation, secondaryAnimation, child) {
        final curved = CurvedAnimation(
          parent: animation,
          curve: Curves.easeOutCubic,
        );
        return FadeTransition(opacity: curved, child: child);
      },
    ).whenComplete(() => chatFocusNode.unfocus());
  }

  void _showRoomEmojiPicker(BuildContext context) {
    const emojis = <String>[
      '😀',
      '😂',
      '🥰',
      '😍',
      '😘',
      '😎',
      '😭',
      '😡',
      '👏',
      '🙏',
      '❤️',
      '💔',
      '🔥',
      '✨',
      '🎉',
      '🎁',
      '🌹',
      '💎',
      '👑',
      '👍',
      '👎',
      '🤝',
      '🥳',
      '😴',
      '🤔',
      '🙈',
      '💯',
      '⭐',
      '🫶',
      '💖',
      '🤣',
      '😇',
      '🤩',
      '😢',
      '💪',
      '🎶',
    ];
    showModalBottomSheet<void>(
      context: context,
      backgroundColor: Colors.black.withValues(alpha: 0.85),
      builder: (sheetContext) => SafeArea(
        child: Padding(
          padding: const EdgeInsets.all(14),
          child: Wrap(
            alignment: WrapAlignment.center,
            spacing: 12,
            runSpacing: 12,
            children: emojis
                .map((emoji) => InkWell(
                      borderRadius: BorderRadius.circular(12),
                      onTap: () {
                        final value = chatController.value;
                        final selection = value.selection;
                        final start = selection.isValid
                            ? selection.start
                            : value.text.length;
                        final end = selection.isValid
                            ? selection.end
                            : value.text.length;
                        final nextText =
                            value.text.replaceRange(start, end, emoji);
                        if (nextText.length <= 100) {
                          chatController.value = TextEditingValue(
                            text: nextText,
                            selection: TextSelection.collapsed(
                                offset: start + emoji.length),
                          );
                        }
                        Navigator.of(sheetContext).pop();
                        chatFocusNode.requestFocus();
                      },
                      child: Padding(
                        padding: const EdgeInsets.all(5),
                        child:
                            Text(emoji, style: const TextStyle(fontSize: 29)),
                      ),
                    ))
                .toList(),
          ),
        ),
      ),
    );
  }

  void _showVisitorsSheet(BuildContext context) {
    showModalBottomSheet<void>(
      context: context,
      backgroundColor: HL.card,
      shape: const RoundedRectangleBorder(
          borderRadius: BorderRadius.vertical(top: Radius.circular(16))),
      builder: (sheetContext) => SafeArea(
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: Text('$audienceCount',
                  style: TextStyle(
                      color: HL.text,
                      fontSize: 17,
                      fontWeight: FontWeight.w700)),
            ),
            const SizedBox(height: 12),
            if (audienceUsers.isEmpty)
              Text('لا يوجد زوار الآن',
                  style: TextStyle(color: HL.textSecondary))
            else
              Wrap(spacing: 8, runSpacing: 8, children: [
                for (final user in audienceUsers)
                  InkWell(
                    customBorder: const CircleBorder(),
                    onTap: () {
                      Navigator.of(sheetContext).pop();
                      _showUserProfile(context, user);
                    },
                    child: HappyNetworkAvatar(
                      url: (user['avatarUrl'] ??
                              user['avatar'] ??
                              user['photoUrl'] ??
                              '')
                          .toString(),
                      size: 44,
                      backgroundColor: HL.surfaceAlt,
                      fallback: const SizedBox.shrink(),
                    ),
                  ),
              ]),
          ]),
        ),
      ),
    );
  }

  /// The classic TGParty bottom bar (buttom_bar_widget.dart default
  /// look), in the reference picture's order, start to end (right to
  /// left): the «إرسال رسالة» field, mail with its real unread badge,
  /// emoji and microphone for the owner / whoever is on a seat, dice,
  /// games, the basic_tool grid and the gift last. Every button is a
  /// TGParty picture; no Material icons in this bar.
  Widget _bottomBar(BuildContext context) {
    final width = MediaQuery.sizeOf(context).width;
    Widget circle(Widget child, VoidCallback? onTap, {double radius = 19}) =>
        InkWell(
          onTap: onTap,
          customBorder: const CircleBorder(),
          child: Container(
            width: radius * 2,
            height: radius * 2,
            alignment: Alignment.center,
            decoration: BoxDecoration(
              color: Colors.white.withValues(alpha: 0.10),
              shape: BoxShape.circle,
            ),
            child: child,
          ),
        );
    Widget picture(String name, double size, VoidCallback? onTap) => InkWell(
          onTap: onTap,
          customBorder: const CircleBorder(),
          child: RoomPictureIcon(name, size: size),
        );
    return SizedBox(
      width: double.infinity,
      height: 52,
      child: Padding(
        padding: const EdgeInsets.fromLTRB(8, 6, 8, 0),
        child: Row(
          textDirection: TextDirection.rtl,
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          children: [
            InkWell(
              onTap: () => _openChatComposer(context),
              borderRadius: BorderRadius.circular(20),
              child: Container(
                width: width * 0.30,
                height: 30,
                padding: const EdgeInsetsDirectional.only(start: 16),
                alignment: AlignmentDirectional.centerStart,
                decoration: BoxDecoration(
                  color: Colors.white.withValues(alpha: 0.20),
                  borderRadius: BorderRadius.circular(20),
                ),
                child: const Text('إرسال رسالة',
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: TextStyle(color: Colors.white, fontSize: 12)),
              ),
            ),
            _UnreadMailButton(accessToken: accessToken),
            circle(
              const CustomPaint(
                  size: Size(26, 26), painter: _EmojiFacePainter()),
              onOpenEmoji,
            ),
            circle(
                Image.asset(
                  selfMicMuted
                      ? 'assets/tgparty/rooms/mic_off.webp'
                      : 'assets/tgparty/rooms/mic_on.webp',
                  width: 24,
                  height: 24,
                  fit: BoxFit.contain,
                ),
                onToggleSelfMic == null
                    ? null
                    : () => unawaited(onToggleSelfMic!()),
                radius: 19.5,
              ),
            picture(
                'dices',
                34,
                onPlayInteraction == null
                    ? null
                    : () => onPlayInteraction!(RoomInteractionKind.dice)),
            picture('games_bar', 30, onOpenGames),
            picture('basic_tool', 36, onRoomTools),
            InkWell(
              onTap: onOpenGifts,
              customBorder: const CircleBorder(),
              child: Image.asset('assets/tgparty/rooms/send_gift_room.png',
                  width: 32, height: 32, fit: BoxFit.contain),
            ),
          ],
        ),
      ),
    );
  }
}

/// The mail button of the classic bar: the message picture in a
/// white-10% circle, with the red unread badge only when the real
/// conversations count says so — never an invented number.
class _UnreadMailButton extends StatefulWidget {
  const _UnreadMailButton({required this.accessToken});
  final String accessToken;

  @override
  State<_UnreadMailButton> createState() => _UnreadMailButtonState();
}

class _UnreadMailButtonState extends State<_UnreadMailButton> {
  int _unread = 0;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    if (widget.accessToken.trim().isEmpty) return;
    try {
      final response = await http.get(
        Uri.parse(
            'https://happy-live-api.taher616270.workers.dev/api/v1/messages/conversations'),
        headers: {'Authorization': 'Bearer ${widget.accessToken}'},
      ).timeout(const Duration(seconds: 10));
      if (response.statusCode != 200 || !mounted) return;
      final decoded = jsonDecode(response.body);
      if (decoded is! Map || decoded['conversations'] is! List) return;
      var total = 0;
      for (final row in decoded['conversations'] as List) {
        if (row is Map && row['unreadCount'] is num) {
          total += (row['unreadCount'] as num).toInt();
        }
      }
      if (mounted && total != _unread) setState(() => _unread = total);
    } catch (_) {
      // No badge without a real count.
    }
  }

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: () => Navigator.of(context).push<void>(
        MaterialPageRoute<void>(
          builder: (_) => ChatsPage(accessToken: widget.accessToken),
        ),
      ),
      customBorder: const CircleBorder(),
      child: Stack(
        clipBehavior: Clip.none,
        children: [
          Container(
            width: 38,
            height: 38,
            alignment: Alignment.center,
            decoration: BoxDecoration(
              color: Colors.white.withValues(alpha: 0.10),
              shape: BoxShape.circle,
            ),
            child: const RoomPictureIcon('message-icon', size: 26),
          ),
          if (_unread > 0)
            Positioned(
              right: -2,
              top: -2,
              child: Container(
                constraints: const BoxConstraints(minWidth: 16, minHeight: 16),
                padding: const EdgeInsets.symmetric(horizontal: 4),
                alignment: Alignment.center,
                decoration: const BoxDecoration(
                  color: Color(0xFFE53935),
                  shape: BoxShape.circle,
                ),
                child: Text(_unread > 99 ? '99+' : '$_unread',
                    style: const TextStyle(color: Colors.white, fontSize: 8)),
              ),
            ),
        ],
      ),
    );
  }
}

/// The TGParty member card (new_profile_body.dart): a white-grey
/// bottom sheet, the face at 80 inside its 125 frame, name, the
/// flag/age/gender/ID identity row, level and charm badges, the
/// received/followers/following statistics when the data carries
/// them, and the pictured actions — follow, gift, mention, message,
/// leave the seat — with the info picture opening kick / mute /
/// moderator / report. Nothing is drawn from invented data.
class UserInfoBottomSheet extends StatefulWidget {
  const UserInfoBottomSheet({
    super.key,
    required this.user,
    required this.isMe,
    required this.canModerate,
    required this.selfMicMuted,
    this.onToggleSelfMic,
    this.onModerateUser,
    this.accessToken = '',
    this.onSendGift,
    this.isOnSeat = false,
    this.canAssignModerator = false,
    this.onMention,
  });

  final Map<String, dynamic> user;
  final bool isMe;
  final bool canModerate;
  final bool selfMicMuted;
  final Future<bool> Function()? onToggleSelfMic;
  final Future<bool> Function(String targetUserId, String action)?
      onModerateUser;
  final String accessToken;
  final Future<void> Function(Map<String, dynamic> user)? onSendGift;
  final bool isOnSeat;
  final bool canAssignModerator;
  final ValueChanged<String>? onMention;

  @override
  State<UserInfoBottomSheet> createState() => _UserInfoBottomSheetState();
}

class _UserInfoBottomSheetState extends State<UserInfoBottomSheet> {
  late bool _following = widget.user['isFollowing'] == true;
  bool _followBusy = false;

  Map<String, dynamic> get user => widget.user;

  String _value(List<String> keys, [String fallback = '']) {
    for (final key in keys) {
      final value = user[key];
      if (value != null &&
          value.toString().trim().isNotEmpty &&
          value.toString() != 'null') {
        return value.toString().trim();
      }
    }
    return fallback;
  }

  int? _number(List<String> keys) {
    for (final key in keys) {
      final value = user[key];
      if (value is num) return value.toInt();
      final parsed = int.tryParse((value ?? '').toString());
      if (parsed != null) return parsed;
    }
    final stats = user['stats'];
    if (stats is Map) {
      for (final key in keys) {
        final value = stats[key];
        if (value is num) return value.toInt();
        final parsed = int.tryParse((value ?? '').toString());
        if (parsed != null) return parsed;
      }
    }
    return null;
  }

  Widget _countryFlag(BuildContext context) {
    final countryName = _value(['countryName', 'country_name', 'country']);
    final countryCode = _value(['countryCode', 'country_code']);
    final savedProfileFlag = countryFlagForProfileName(countryName);
    if (savedProfileFlag == 'SOUTH_ARABIA') {
      return const SquareCountryFlag('SOUTH_ARABIA', size: 20);
    }
    if (countryName.isNotEmpty) {
      for (final country in CountryService().getAll()) {
        final translated = country.getTranslatedName(context) ?? country.name;
        if (translated.trim() == countryName ||
            country.name.trim().toLowerCase() == countryName.toLowerCase()) {
          return SquareCountryFlag(country.flagEmoji, size: 20);
        }
      }
    }
    if (savedProfileFlag.isNotEmpty) {
      return SquareCountryFlag(savedProfileFlag, size: 20);
    }
    final code = countryCode.toUpperCase().replaceAll(RegExp(r'\s+'), '');
    if (code.length == 2 &&
        code.codeUnits.every((unit) => unit >= 65 && unit <= 90)) {
      return SquareCountryFlag(
          String.fromCharCodes(code.codeUnits.map((u) => 0x1F1E6 + u - 65)),
          size: 20);
    }
    return const SizedBox.shrink();
  }

  void _openFullProfile(BuildContext context) {
    final userId = _value(['userId', 'id', 'user_id']);
    if (userId.isEmpty || widget.accessToken.trim().isEmpty) {
      showCenteredNotification(
          context, const SnackBar(content: Text('تعذر فتح الملف الشخصي')));
      return;
    }
    Navigator.of(context).push(MaterialPageRoute<void>(
      builder: (_) => PublicProfilePage(
        name: _value(['name', 'displayName', 'username'], 'مستخدم'),
        userId: userId,
        accessToken: widget.accessToken,
        userCode: _value([
          'userCode',
          'happyId',
          'gaboId',
          'publicId',
          'happy_id',
          'gabo_id'
        ]),
        photoUrl: _value(['avatarUrl', 'avatar', 'photoUrl']),
        bio: _value(['bio', 'about']),
      ),
    ));
  }

  Future<void> _toggleFollow() async {
    final userId = _value(['userId', 'id', 'user_id']);
    if (_followBusy || userId.isEmpty || widget.accessToken.trim().isEmpty) {
      return;
    }
    setState(() => _followBusy = true);
    try {
      final response = await http.post(
        Uri.parse(
            'https://happy-live-api.taher616270.workers.dev/api/v1/users/${Uri.encodeComponent(userId)}/follow'),
        headers: {'Authorization': 'Bearer ${widget.accessToken}'},
      ).timeout(const Duration(seconds: 12));
      final decoded = jsonDecode(response.body);
      if (response.statusCode == 200 &&
          decoded is Map &&
          decoded['ok'] == true &&
          mounted) {
        setState(() => _following = decoded['following'] == true);
      } else if (mounted) {
        showCenteredNotification(
            context, const SnackBar(content: Text('تعذر تحديث المتابعة')));
      }
    } catch (_) {
      if (mounted) {
        showCenteredNotification(
            context, const SnackBar(content: Text('تعذر تحديث المتابعة')));
      }
    } finally {
      if (mounted) setState(() => _followBusy = false);
    }
  }

  Future<void> _report() async {
    final userId = _value(['userId', 'id', 'user_id']);
    var ok = false;
    try {
      final response = await http
          .post(
            Uri.parse(
                'https://happy-live-api.taher616270.workers.dev/api/v1/profile/${Uri.encodeComponent(userId)}/report'),
            headers: {
              'Authorization': 'Bearer ${widget.accessToken}',
              'Content-Type': 'application/json',
            },
            body: jsonEncode({'reason': 'بلاغ من بطاقة العضو في الغرفة'}),
          )
          .timeout(const Duration(seconds: 15));
      ok = response.statusCode >= 200 && response.statusCode < 300;
    } catch (_) {}
    if (mounted) {
      showCenteredNotification(
          context,
          SnackBar(
              content: Text(ok ? 'تم إرسال البلاغ' : 'تعذر إرسال البلاغ')));
    }
  }

  void _infoSheet(BuildContext context) {
    final userId = _value(['userId', 'id', 'user_id']);
    final isModerator = user['isRoomModerator'] == true;
    Future<void> moderate(String action) async {
      final ok = await widget.onModerateUser?.call(userId, action) ?? false;
      if (ok && mounted) Navigator.of(context).pop();
    }

    Widget row(String label, VoidCallback onTap) => InkWell(
          onTap: onTap,
          child: Padding(
            padding: const EdgeInsets.symmetric(vertical: 14),
            child: Text(label,
                textAlign: TextAlign.center,
                style: const TextStyle(fontSize: 15, color: Colors.black87)),
          ),
        );
    showModalBottomSheet<void>(
      context: context,
      backgroundColor: Colors.transparent,
      builder: (sheetContext) => Directionality(
        textDirection: TextDirection.rtl,
        child: SafeArea(
          top: false,
          child: Padding(
            padding: const EdgeInsets.fromLTRB(10, 0, 10, 10),
            child: Column(mainAxisSize: MainAxisSize.min, children: [
              Container(
                decoration: BoxDecoration(
                  color: Colors.white,
                  borderRadius: BorderRadius.circular(12),
                ),
                child: Column(mainAxisSize: MainAxisSize.min, children: [
                  if (widget.canModerate) ...[
                    row('طرد من الغرفة', () {
                      Navigator.of(sheetContext).pop();
                      moderate('kick');
                    }),
                    const Divider(height: 0.5),
                  ],
                  if (widget.canModerate && widget.isOnSeat) ...[
                    row(widget.selfMicMuted ? 'إلغاء الكتم' : 'كتم', () {
                      Navigator.of(sheetContext).pop();
                      moderate('toggle_mute');
                    }),
                    const Divider(height: 0.5),
                  ],
                  if (widget.canAssignModerator) ...[
                    row(isModerator ? 'إزالة المشرف' : 'تعيين مشرف', () {
                      Navigator.of(sheetContext).pop();
                      moderate(isModerator
                          ? 'remove_moderator'
                          : 'assign_moderator');
                    }),
                    const Divider(height: 0.5),
                  ],
                  row('إبلاغ', () {
                    Navigator.of(sheetContext).pop();
                    _report();
                  }),
                ]),
              ),
              const SizedBox(height: 8),
              InkWell(
                onTap: () => Navigator.of(sheetContext).pop(),
                borderRadius: BorderRadius.circular(8),
                child: Container(
                  height: 50,
                  alignment: Alignment.center,
                  decoration: BoxDecoration(
                    color: Colors.white,
                    borderRadius: BorderRadius.circular(8),
                  ),
                  child: const Text('إلغاء',
                      style: TextStyle(fontSize: 15, color: Colors.black87)),
                ),
              ),
            ]),
          ),
        ),
      ),
    );
  }

  Widget _action(String icon, String label, VoidCallback? onTap,
      {double iconSize = 30}) {
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(12),
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 4),
        child: Column(mainAxisSize: MainAxisSize.min, children: [
          SizedBox(
            width: 30,
            height: 30,
            child: Center(child: RoomPictureIcon(icon, size: iconSize)),
          ),
          const SizedBox(height: 4),
          Text(label,
              style: const TextStyle(fontSize: 11, color: Colors.black87)),
        ]),
      ),
    );
  }

  Widget _stat(String label, int value) => Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Text(_compactRoomNumber(value.toDouble()),
              style: const TextStyle(
                  fontSize: 16,
                  fontWeight: FontWeight.w700,
                  color: Colors.black)),
          const SizedBox(height: 4),
          Text(label,
              style: const TextStyle(fontSize: 11, color: Colors.black54)),
        ],
      );

  @override
  Widget build(BuildContext context) {
    final name = _value(['name', 'displayName', 'username'], 'مستخدم');
    final id = _value(
        ['userCode', 'happyId', 'gaboId', 'publicId', 'happy_id', 'gabo_id']);
    final avatar = _value(['avatarUrl', 'avatar', 'photoUrl']);
    final frameUrl = _value(['frameUrl', 'frame_url']);
    final age = _number(['age']);
    final gender = _value(['gender']).toLowerCase();
    final wealthBadge = _value(['wealthBadgeUrl', 'wealth_badge_url']);
    final charmBadge = _value(['charmBadgeUrl', 'charm_badge_url']);
    final vipBadge = _value(['vipBadgeUrl', 'vip_badge_url']);
    final wealthLevel = _number(['wealthLevel', 'wealth_level']);
    final charmLevel = _number(['charmLevel', 'charm_level']);
    final received = _number(['received', 'receivedGifts', 'giftReceived']);
    final followers = _number(['followers', 'followersCount']);
    final following = _number(['following', 'followingCount']);
    final flag = _countryFlag(context);

    return Directionality(
      textDirection: TextDirection.rtl,
      child: ConstrainedBox(
        constraints: BoxConstraints(
          maxHeight: MediaQuery.sizeOf(context).height * 0.75,
          minHeight: 300,
        ),
        child: Container(
          decoration: const BoxDecoration(
            color: Color(0xFFF2F2F5),
            borderRadius: BorderRadius.vertical(top: Radius.circular(8)),
          ),
          child: Stack(children: [
            SingleChildScrollView(
              padding: EdgeInsets.fromLTRB(
                  16, 35, 16, MediaQuery.paddingOf(context).bottom + 16),
              child: Column(mainAxisSize: MainAxisSize.min, children: [
                GestureDetector(
                  onTap: () => _openFullProfile(context),
                  child: SizedBox(
                    width: 125,
                    height: 125,
                    child: Stack(
                      alignment: Alignment.center,
                      clipBehavior: Clip.none,
                      children: [
                        Container(
                          width: 80,
                          height: 80,
                          decoration: const BoxDecoration(
                            shape: BoxShape.circle,
                            color: Color(0xFFD9D9E3),
                          ),
                          clipBehavior: Clip.antiAlias,
                          child: avatar.startsWith('https://')
                              ? HappyNetworkImage(avatar, fit: BoxFit.cover)
                              : Center(
                                  child: Text(
                                    name.characters.first,
                                    style: const TextStyle(
                                        fontSize: 32, color: Colors.white),
                                  ),
                                ),
                        ),
                        if (frameUrl.startsWith('https://') &&
                            !frameUrl.toLowerCase().contains('.svga'))
                          IgnorePointer(
                            child: HappyNetworkImage(frameUrl,
                                width: 125, height: 125, fit: BoxFit.contain),
                          ),
                      ],
                    ),
                  ),
                ),
                const SizedBox(height: 6),
                ConstrainedBox(
                  constraints: const BoxConstraints(maxWidth: 220),
                  child: Text(name,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      textAlign: TextAlign.center,
                      style: const TextStyle(
                          fontSize: 18,
                          fontWeight: FontWeight.w500,
                          color: Colors.black)),
                ),
                const SizedBox(height: 6),
                Row(
                  mainAxisAlignment: MainAxisAlignment.center,
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    flag,
                    if (age != null) ...[
                      const SizedBox(width: 6),
                      Text('$age',
                          style: const TextStyle(
                              fontSize: 12, color: Colors.black54)),
                    ],
                    if (gender == 'male' || gender == 'female') ...[
                      const SizedBox(width: 6),
                      Text(gender == 'male' ? '♂' : '♀',
                          style: TextStyle(
                              fontSize: 14,
                              color: gender == 'male'
                                  ? const Color(0xFF258BE8)
                                  : const Color(0xFFE66A9B))),
                    ],
                    if (id.isNotEmpty) ...[
                      const SizedBox(width: 8),
                      Text('ID: $id',
                          style: const TextStyle(
                              fontSize: 12, color: Colors.black54)),
                      const SizedBox(width: 2),
                      InkWell(
                        onTap: () {
                          Clipboard.setData(ClipboardData(text: id));
                          showCenteredNotification(context,
                              const SnackBar(content: Text('تم النسخ')));
                        },
                        customBorder: const CircleBorder(),
                        child: const Padding(
                          padding: EdgeInsets.all(3),
                          child: CustomPaint(
                              size: Size(14, 14),
                              painter: _CopyIconPainter(color: Colors.black45)),
                        ),
                      ),
                    ],
                  ],
                ),
                if (wealthBadge.isNotEmpty ||
                    charmBadge.isNotEmpty ||
                    vipBadge.isNotEmpty ||
                    wealthLevel != null ||
                    charmLevel != null) ...[
                  const SizedBox(height: 8),
                  Wrap(
                    alignment: WrapAlignment.center,
                    spacing: 6,
                    children: [
                      if (vipBadge.startsWith('https://'))
                        HappyNetworkImage(vipBadge,
                            height: 20, fit: BoxFit.contain),
                      if (wealthBadge.startsWith('https://'))
                        HappyNetworkImage(wealthBadge,
                            height: 20, fit: BoxFit.contain)
                      else if (wealthLevel != null)
                        _levelCapsule('Lv.$wealthLevel'),
                      if (charmBadge.startsWith('https://'))
                        HappyNetworkImage(charmBadge,
                            height: 20, fit: BoxFit.contain)
                      else if (charmLevel != null)
                        _levelCapsule('♥ $charmLevel'),
                    ],
                  ),
                ],
                if (received != null ||
                    followers != null ||
                    following != null) ...[
                  const SizedBox(height: 10),
                  Padding(
                    padding: const EdgeInsets.symmetric(
                        horizontal: 20, vertical: 10),
                    child: Row(
                      mainAxisAlignment: MainAxisAlignment.spaceEvenly,
                      children: [
                        if (received != null) _stat('المستلَم', received),
                        if (followers != null) _stat('المتابِعون', followers),
                        if (following != null) _stat('المتابَعون', following),
                      ],
                    ),
                  ),
                ],
                const SizedBox(height: 14),
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceEvenly,
                  children: [
                    if (widget.isMe)
                      _action('ic_user_info_home', 'بروفايل',
                          () => _openFullProfile(context))
                    else ...[
                      _action(
                        _following
                            ? 'ic_user_info_attentioned'
                            : 'ic_user_info_add_attention',
                        _following ? 'جارٍ المتابعة' : 'متابعة',
                        _followBusy ? null : _toggleFollow,
                      ),
                      if (widget.onSendGift != null)
                        _action('ic_user_info_send_gift', 'هدية', () async {
                          Navigator.of(context).pop();
                          await widget.onSendGift!(user);
                        }),
                      if (widget.onMention != null)
                        _action('ic_user_info_at_user', 'منشن', () {
                          Navigator.of(context).pop();
                          widget.onMention!(name);
                        }),
                      _action('ic_user_info_message', 'رسالة', () {
                        Navigator.of(context).push<void>(
                          MaterialPageRoute<void>(
                            builder: (_) =>
                                ChatsPage(accessToken: widget.accessToken),
                          ),
                        );
                      }),
                    ],
                    if (widget.isOnSeat && (widget.isMe || widget.canModerate))
                      _action('down', 'نزول من المقعد', () async {
                        final ok = widget.isMe
                            ? await widget.onModerateUser?.call(
                                    _value(['userId', 'id', 'user_id']),
                                    'lower') ??
                                false
                            : await widget.onModerateUser?.call(
                                    _value(['userId', 'id', 'user_id']),
                                    'lower') ??
                                false;
                        if (ok && context.mounted) {
                          Navigator.of(context).pop();
                        }
                      }, iconSize: 20),
                  ],
                ),
              ]),
            ),
            if (!widget.isMe)
              PositionedDirectional(
                start: 30,
                top: 15,
                child: InkWell(
                  onTap: () => _infoSheet(context),
                  customBorder: const CircleBorder(),
                  child: const Padding(
                    padding: EdgeInsets.all(4),
                    child: RoomPictureIcon('ic_user_info_operator', size: 25),
                  ),
                ),
              ),
          ]),
        ),
      ),
    );
  }

  Widget _levelCapsule(String label) => Container(
        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
        decoration: BoxDecoration(
          color: Colors.black.withValues(alpha: 0.08),
          borderRadius: BorderRadius.circular(999),
        ),
        child: Text(label,
            style: const TextStyle(fontSize: 11, color: Colors.black87)),
      );
}

class _SeatRoleMark extends StatelessWidget {
  const _SeatRoleMark({required this.isOwner, required this.size});

  final bool isOwner;
  final double size;

  @override
  Widget build(BuildContext context) {
    return Semantics(
      label: isOwner ? 'المالك' : 'مشرف',
      child: ExcludeSemantics(
        child: Container(
          key: ValueKey(isOwner ? 'seatRoleOwner' : 'seatRoleAdmin'),
          width: size,
          height: size,
          decoration: BoxDecoration(
            color: isOwner ? const Color(0xFFFFB300) : const Color(0xFF2962FF),
            shape: BoxShape.circle,
          ),
          alignment: Alignment.center,
          child: CustomPaint(
            size: Size(
                size * (isOwner ? 0.72 : 0.64), size * (isOwner ? 0.72 : 0.64)),
            painter: _RoleMarkPainter(
              isOwner: isOwner,
              color: isOwner ? const Color(0xFF2B1A00) : Colors.white,
            ),
          ),
        ),
      ),
    );
  }
}

/// The floating mini-window a minimized room leaves behind
/// (room_shell_layer.dart): the room cover filling a rounded card,
/// its name and owner ID over a dark foot, and a close button.
/// Dragging, edge snapping and tap-to-restore are the host's job.
class RoomMiniWindow extends StatelessWidget {
  const RoomMiniWindow({
    super.key,
    required this.name,
    required this.ownerCode,
    required this.coverUrl,
    required this.onClose,
  });

  final String name;
  final String ownerCode;
  final String coverUrl;
  final VoidCallback onClose;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: 132,
      height: 168,
      decoration: BoxDecoration(
        color: const Color(0xFF1D0B3D),
        borderRadius: BorderRadius.circular(18),
        boxShadow: [
          BoxShadow(
            color: Colors.black.withValues(alpha: 0.45),
            blurRadius: 18,
            offset: const Offset(0, 8),
          ),
        ],
      ),
      clipBehavior: Clip.antiAlias,
      child: Stack(
        fit: StackFit.expand,
        children: [
          if (coverUrl.startsWith('https://'))
            HappyNetworkImage(coverUrl, fit: BoxFit.cover),
          const DecoratedBox(
            decoration: BoxDecoration(
              gradient: LinearGradient(
                begin: Alignment.topCenter,
                end: Alignment.bottomCenter,
                colors: [Colors.transparent, Color(0xCC000000)],
                stops: [0.45, 1],
              ),
            ),
          ),
          PositionedDirectional(
            start: 6,
            top: 6,
            child: InkWell(
              onTap: onClose,
              customBorder: const CircleBorder(),
              child: Container(
                width: 24,
                height: 24,
                alignment: Alignment.center,
                decoration: BoxDecoration(
                  color: Colors.black.withValues(alpha: 0.45),
                  shape: BoxShape.circle,
                ),
                child: const Text('×',
                    style: TextStyle(
                        color: Colors.white, fontSize: 16, height: 1)),
              ),
            ),
          ),
          Positioned(
            left: 8,
            right: 8,
            bottom: 10,
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                Text(name,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    textAlign: TextAlign.center,
                    style: const TextStyle(
                        color: Colors.white,
                        fontSize: 13,
                        fontWeight: FontWeight.w600)),
                const SizedBox(height: 2),
                Text('ID: $ownerCode',
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style:
                        const TextStyle(color: Colors.white70, fontSize: 10)),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class ExitMenuOverlay extends StatefulWidget {
  final VoidCallback onLeave;
  final VoidCallback onMinimize;
  final String accessToken;
  final String currentRoomId;

  const ExitMenuOverlay({
    super.key,
    required this.onLeave,
    required this.onMinimize,
    required this.accessToken,
    required this.currentRoomId,
  });

  static Future<void> show(
    BuildContext context, {
    required VoidCallback onLeave,
    required VoidCallback onMinimize,
    required String accessToken,
    required String currentRoomId,
  }) {
    return Navigator.of(context).push(PageRouteBuilder(
      opaque: false,
      barrierColor: Colors.black.withValues(alpha: 0.35),
      transitionDuration: const Duration(milliseconds: 260),
      pageBuilder: (_, __, ___) => ExitMenuOverlay(
          onLeave: onLeave,
          onMinimize: onMinimize,
          accessToken: accessToken,
          currentRoomId: currentRoomId),
      transitionsBuilder: (_, animation, __, child) {
        final curve =
            CurvedAnimation(parent: animation, curve: Curves.easeOutCubic);
        return SlideTransition(
          position: Tween<Offset>(begin: const Offset(1, 0), end: Offset.zero)
              .animate(curve),
          child: child,
        );
      },
    ));
  }

  @override
  State<ExitMenuOverlay> createState() => _ExitMenuOverlayState();
}

class _ExitMenuOverlayState extends State<ExitMenuOverlay> {
  List<Map<String, dynamic>> _rooms = const [];
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final response = await http.get(
        Uri.parse(
            'https://happy-live-api.taher616270.workers.dev/api/v1/rooms'),
        headers: {'Authorization': 'Bearer ${widget.accessToken}'},
      ).timeout(const Duration(seconds: 15));
      final decoded = jsonDecode(response.body);
      if (!mounted) return;
      setState(() {
        _rooms = decoded is Map && decoded['rooms'] is List
            ? (decoded['rooms'] as List)
                .whereType<Map>()
                .map((e) => Map<String, dynamic>.from(e))
                .toList()
            : const [];
        _loading = false;
      });
    } catch (_) {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _switch(Map<String, dynamic> room) async {
    if ('${room['id']}' == widget.currentRoomId) {
      Navigator.of(context).pop();
      return;
    }
    final navigator = Navigator.of(context);
    navigator.pop();
    await navigator.pushReplacement(MaterialPageRoute<void>(
      builder: (_) => RoomPage(room: room, accessToken: widget.accessToken),
    ));
  }

  Widget _circleAction(String b64, String label, VoidCallback onTap) {
    return GestureDetector(
      onTap: onTap,
      child: Column(mainAxisSize: MainAxisSize.min, children: [
        Container(
          padding: const EdgeInsets.all(15),
          decoration: BoxDecoration(
            color: HL.primary,
            shape: BoxShape.circle,
          ),
          child: Image.memory(base64Decode(b64),
              width: 32, height: 32, color: HL.onPrimary),
        ),
        const SizedBox(height: 8),
        Text(label,
            style: TextStyle(
                color: HL.text, fontSize: 15, fontWeight: FontWeight.w600)),
      ]),
    );
  }

  Widget _roomCard(Map<String, dynamic> room) {
    final cover =
        '${room['cover'] ?? room['imageUrl'] ?? room['ownerImage'] ?? ''}';
    final gifts = '${room['giftPrice'] ?? room['diamonds'] ?? ''}';
    return GestureDetector(
      onTap: () => _switch(room),
      child: Container(
        padding: const EdgeInsets.all(8),
        decoration: BoxDecoration(
          gradient: LinearGradient(
            begin: Alignment.topRight,
            end: Alignment.bottomLeft,
            colors: [HL.surfaceAlt, HL.card],
          ),
          borderRadius: BorderRadius.circular(16),
          border: Border.all(color: HL.primary),
        ),
        child: Row(children: [
          ClipRRect(
            borderRadius: BorderRadius.circular(10),
            child: SizedBox(
              width: 72,
              height: 72,
              child: cover.startsWith('http')
                  ? HappyNetworkImage(cover, fit: BoxFit.cover)
                  : Container(
                      color: HL.surfaceAlt,
                      alignment: Alignment.center,
                      child: Text('${room['name'] ?? 'غ'}'.characters.first,
                          style: TextStyle(
                              color: HL.primary,
                              fontSize: 28,
                              fontWeight: FontWeight.w800))),
            ),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
                mainAxisAlignment: MainAxisAlignment.center,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(children: [
                    Expanded(
                      child: Text('${room['name'] ?? 'غرفة'}',
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: TextStyle(
                              color: HL.text,
                              fontSize: 15,
                              fontWeight: FontWeight.w600)),
                    ),
                    if ('${room['country'] ?? ''}'.trim().isNotEmpty)
                      Padding(
                        padding: const EdgeInsetsDirectional.only(start: 6),
                        child: Text('${room['country']}',
                            style: const TextStyle(fontSize: 16)),
                      ),
                  ]),
                  const SizedBox(height: 8),
                  Row(children: [
                    const RoomPictureIcon('sound_wave', size: 14),
                    const SizedBox(width: 4),
                    Text('${room['visitorsCount'] ?? 0}',
                        style:
                            TextStyle(color: HL.textSecondary, fontSize: 12)),
                    if (gifts.isNotEmpty && gifts != 'null') ...[
                      const SizedBox(width: 12),
                      const RoomPictureIcon('tiger_coin_icon', size: 14),
                      const SizedBox(width: 4),
                      Text(_compactRoomNumber(double.tryParse(gifts) ?? 0),
                          style:
                              TextStyle(color: HL.textSecondary, fontSize: 12)),
                    ],
                  ]),
                ]),
          ),
          const SizedBox(width: 8),
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
            decoration: BoxDecoration(
              color: HL.primary,
              borderRadius: BorderRadius.circular(12),
            ),
            child: Text('حفلة',
                style: TextStyle(
                    color: HL.onPrimary,
                    fontSize: 11,
                    fontWeight: FontWeight.w600)),
          ),
        ]),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final width = MediaQuery.sizeOf(context).width * 0.82;
    return Directionality(
      textDirection: TextDirection.rtl,
      child: Scaffold(
        backgroundColor: Colors.transparent,
        body: Row(children: [
          Container(
            width: width,
            decoration: BoxDecoration(
              color: HL.background,
              borderRadius:
                  const BorderRadius.horizontal(left: Radius.circular(24)),
            ),
            child: SafeArea(
              left: false,
              child: Padding(
                padding: const EdgeInsets.only(top: 24, bottom: 16),
                child: Column(children: [
                  Text('المزيد من الغرف',
                      style: TextStyle(
                          color: HL.text,
                          fontSize: 18,
                          fontWeight: FontWeight.w700)),
                  const SizedBox(height: 12),
                  Expanded(
                    child: _loading
                        ? const Center(child: CircularProgressIndicator())
                        : _rooms.isEmpty
                            ? Center(
                                child: Column(
                                mainAxisSize: MainAxisSize.min,
                                children: [
                                  Text('لا توجد غرف',
                                      style:
                                          TextStyle(color: HL.textSecondary)),
                                  const SizedBox(height: 12),
                                  TextButton(
                                    onPressed: () {
                                      setState(() => _loading = true);
                                      _load();
                                    },
                                    child: const Text('إعادة المحاولة'),
                                  ),
                                ],
                              ))
                            : ListView.separated(
                                padding:
                                    const EdgeInsets.symmetric(horizontal: 12),
                                itemCount: _rooms.length,
                                separatorBuilder: (_, __) =>
                                    const SizedBox(height: 12),
                                itemBuilder: (context, i) =>
                                    _roomCard(_rooms[i]),
                              ),
                  ),
                  const SizedBox(height: 12),
                  Row(
                    mainAxisAlignment: MainAxisAlignment.spaceEvenly,
                    children: [
                      _circleAction(_miniRoomIcon, 'تصغير', () {
                        Navigator.of(context).pop();
                        widget.onMinimize();
                      }),
                      _circleAction(_exitRoomIcon, 'خروج', () {
                        Navigator.of(context).pop();
                        widget.onLeave();
                      }),
                    ],
                  ),
                ]),
              ),
            ),
          ),
          Expanded(
            child: GestureDetector(
              behavior: HitTestBehavior.opaque,
              onTap: () => Navigator.of(context).pop(),
            ),
          ),
        ]),
      ),
    );
  }
}

const String _miniRoomIcon =
    'iVBORw0KGgoAAAANSUhEUgAAAQAAAAEACAMAAABrrFhUAAAACXBIWXMAAAdhAAAHYQGVw7i2AAABgFBMVEUAAAAAAAAAAAAAAAAA'
    'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA'
    'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA'
    'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA'
    'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA'
    'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAURmmr'
    'AAAAf3RSTlMAXl0TRekElWsFlmb0GWnS9gZG4z/5GvWaGz6dnG2Yx+H4CHIJ2S7aL+JBjHwBM99EyN1Vs8zcVxy5xpObc3R+f7jL'
    '3kl7b1B98UBN8FZM8iso1TeEt4tgFBEQz6vztepf5Wit0OTgYgMCrGG77iXOFev+qVHR6LqXlPpY+/yqvJMu4wAABJJJREFUeNrt'
    '3dVym2cUheFlWZKl2DFTkqZhhlLKzBRmxsaQmG0ZlF9at96jTJ3G8p7Mp/9gw3MH7/o8PtFIGyGEEEIIIYQQQgghhBBCCCGEoNL0'
    'tesP5z/o+/HUySocmpqc4GuL3x6GN5evcrOhYfjyy3m+KfsN2iy8fNFXGhna11UcwLsqNPiWp1Bl13v/NZT2DqT3s74bilT6udmx'
    '48n95NBBaFFe5//0rCT3k4egxTrfkhWT+1kqQ4cKtzA7l9pPDkOFXf3cylpyP29ChT3cWhGyVxm3cQMaLLRqWEt8f/IeNHjJFup3'
    'E/s5AQ2esZULif38FBrU2Mqvif08Bw0W2cqG9P9P8j00WGIry8L7i85CA7bUTOz/7IzdAV5llBWgfYCk92dtSv0ASe9/6TLUD5Dy'
    '/o2L0D9Awvs3OmBgAOP98gDG++UBjPfLAxjvlwcw3i8PYLxfHsB4vzyA8X55AOP98gDG++UBjPfLAxjvlwcw3i8PYLxfHsB4vzyA'
    '8X55AOP98gDG++UBjPfLAxjvlwcw3i8PYLtfHuBJg7JGAcpRYPz9Ae/98N4P7/3w3g/v/fDeD+/98N4P7/3w3g/v/fDeD+/98N4P'
    '7/3w3o+EfocDPG9uZ+OPC3dsDyCrrw0aH0A2M+d8AP550fkAzFacD8AHR50PwCNV5wOw4n2A1arzAVj0PsCG9wH2eR9gP7RYYi4O'
    'QItHzMUqtKgxF/PQ4gVz0YQWt5iLArS4nTEH9U6oMc4crEOP0R62Xc9OKNLLtuuGKjvYZhvQpdzmBbrK0KZ3jG3T0w2FRscztkX2'
    '/k7o1Pm4WVtlktV/ljs64zfGQwghhBBCCCGE0J77P0xS6rt/6zYECu7/JMm+GYVClX62zVgvtCmvs612lOH8A4suqFJh2/VCkdEx'
    'tl3/F9BjD3MwDjUWMuYg64QWk8zFY2jxjLm4Dy36mIt70GKRuShBiwPMxRK0OMF8QIuPvA/Q5X2AQe8DDJScD4C93gcYOOZ8ABzv'
    'cT4AVjLnA6A463wAzK05HwAortV9DwDc/eT0183tPLc8QML97xa899N7P73303s/vffTez+999N7P73303s/vffTez+999N7P733'
    '03s/vfcTyhUalDWe2Brg3e//NtmSi34IA5jvFwYw3y8MYL5fGMB8vzCA+X5pAOv94gDG++UBjPfLAxjvlwcw3i8PYLxfHsB4vzyA'
    '8X55AOP98gDG++UBjPfLAxjvlwcw3i8PYLxfHsB4vzyAuX6rA/zdoKxRgNUBrpxPeH8DA0xdTXh/CwNMJry/hQGmJxLe38IA1xL7'
    'saz8y9PXU+/fdim//3MjsR+nld//mZf//rf3ufL7P/sT+3GnzhY6oEFN6hfN6L7/82Xy/e9B3fd/TknvL5tRff/nZHI/5mY13/+p'
    'Lkr9smKm+f7Pd2K/bOWB4vs/h4fEftnRI4rv/wzXxX5ZtVLSe//nKeV+WfXDja9OjOi8/9M9wjdd+h2+7B7iZrUr8ObgoUd87ePC'
    'NBwq/3XzYe3nn879cPZM/MZ4CCGEEEIIIYQQQgghhBBCCEGlfwE1gLEu5o1l7QAAAABJRU5ErkJggg==';
const String _exitRoomIcon =
    'iVBORw0KGgoAAAANSUhEUgAAAQAAAAEACAMAAABrrFhUAAAACXBIWXMAAAdiAAAHYgE4epnbAAAC8VBMVEUAAAAAAAAAAAAAAAAA'
    'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA'
    'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA'
    'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA'
    'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA'
    'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA'
    'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA'
    'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA'
    'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA'
    'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA'
    'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAADF5N8AAAA+3RS'
    'TlMA//79/O/7iN3W6wQCEkd8sQ8L5hfpcIDRkfIHDBARJFVE7Nwm7cvlI3aG9z1L4ii23jjYSHE1We7A9jAzPlaQ4X28V291rU6P'
    'FRp4v+TCFqdassnSIL6oHs2KyEMypKs7N26LnqxiYHnGZ510G8OaqV0dXHtGLIeS55hBZZSZ36N6c1KJl5V/4DRkSWqhH5+w11sq'
    'zhOTUdPZPIRFKy+9gaXBm0A/gzquKSIhX6azSq/axbqiymzP4y4U1JaNLbVphX5ot1PVUFRrHDnQchhhWLgx25zogsReTycZx/ht'
    '8bu0jPQKuarzZiXqzPAId00O9Uz6+Q0JBgUDAdbrnh4AAAp2SURBVHja7d3lc1vHHsbx55Fsme3YThyww8zUJG24TdomKTPzLdNl'
    'ZsYyM3ObhrHhhpkZnThxzCjp1Z25L27J3t0De86JvZ8/QDP6zmh2z29XEgzDMAzDMAzDMAzDMAzDMAzDMPSrGPH2rOLq6uJZj26u'
    'RfPT7cFK/l/l9lNoXuqORvgN1TeWohk59QK/Y/8+NBtbi9mAufPQTJwqZoPmbkSzULqejThdh+bgKBv1BpqBbhE2qmgjmr4HKbAQ'
    'TV5FJQWO1aKpG0GhCWjq3qbQb9HUzaLQfjR1qRRqhaauhkIH0NRRwgQwAUwAE8AEMAFMABPABFBQMXDUlBh81G3ioJRUFqWclzXK'
    '8wADW++qJMlw8n/25MMPsU/a8CuDhxV6GeD94/ya3PNL4bnh6/lNf6/yLEDF4yF+U9d34bG8an5baFzMmwB7t/E7EnrDU3exIR/U'
    'exFgXjEbchQe+hsb9mZcf4DHctmwZfDMv9mYDdoDpE1nY4bBIz8IszE1A3UHeIiNCj8FT1wYYeMGaQ6Q0Y6Nq66CB97pS5HRegNk'
    'UWTkGGj34SEKjdMaIJ5MoZK90Cx7KMWStQYYRYmUCmiVfiVlntYZ4CBlPo9Dp9aU6qQzwDhKnQuNysOUytMZ4DpKhaugzd4Syt2o'
    'M8C1lEs8BU1KF1DByzoDHKGCq/OhxxdUcVBngO1UkQQt+oWpYoLOAO9RRcL70CBnG5UM1BngSypJLoD7fkkluXGdAZ6tppLfwHVn'
    'hajkOegMgCNUEuoMl2VfQiWhV/UGyKSaAbW+rADk3dAbID6dav4MV+2toZLKXpoDYGs1lRzoCDcdoZrl0B0AvammBVz0CtVsh/4A'
    '8e1UcxZcE31SMXqaBwGQ1oJKVqbBLcOo5NpSeBEA9cep5E64JPtsquhR69nR2Gmq6F4Bd/yYKqa1hFcBMD+FKi6CK3JSqSD1GngX'
    'AB93oYJWhXDDQ1SQkAkvA+DmCBXkwQWlPalgA7wNgPOpILcUzs2mgk/hdQBcTgUPwLH68ZQbWuh9gJwXKTc4CqeuoFzkDngfAOsS'
    'KDcBTp1DuffgRwD0odxhONQtRKk59f4EqG9DqdApOHMXpaoXwZ8AeK1a+4S4vhWljsKvABhHqR1RODGBUsXt/QvQIZVSX8KJ8yh1'
    'Ev4FwBJKbYEDa0OUmRPzM0CsDWXC+2DfGkq9Aj8DIJNSy2Hf65S5Cf4GwCydn4GMCGX6+x1gFWWqO8CuTygzJ+53gHgbylwBuz5X'
    'WGP8DoDNlDkBmwqPUWJ8zP8AsfGUKCqFPVU6LiRRQsfFrUzYcyMlIg8HIcAPEyjxMuy5nxItEIQAGESJt2BLXQ0lqoIRYBUl+ubD'
    'jncpkRgNRoBoIiVuhx1ZlJiJYATA5XpOSLZQ4vmgBBhLiSOwIb2EYiNzghKg9gDFEuOw7iM9NxAooef+xmOwrj8lDgYnwDAdlyXO'
    'p8Qo2BGmUBh2DKfEMFj3PYodisGOdhRKhB1p7Sj2KKzbT7EVsGUohRbAlsMUewTWlVAsC7ZcoOXRdRnFusCyhykxFbbkUWg2bCmn'
    'xGWwqh8lPoYtvUIUCNl9VUqsg1WdKFaZruO09WLYkz6SYqtcn4jfAJv6abnc2IZiJ2HVTor9HnZdqeMw+zrXZ1d/odhO2HWqhI1I'
    '7Ai7+lDsOdcnwmtgW2YCG5TQH7bluT4Znk6x1bBvYogNCB3U92O1PAdWTaPYu3BgbCW/o++P4MDNFEuBVXMpthdODE/mt3QdDSd+'
    'SrHBsCpXurVypC6rO7+myx9K4cgUig2AVcUU6wCHCjZtOcb/OTbo3gI4dBnFesKqsylWC+eir+7ZvXvPq1E4l0GxVm4/t7MOgZLt'
    '+uPgSIpFESg5FCuBVTUUiyFQ6ih2DFYdoFg2AmUyxYpcXwWuR6D0cn0V2EaxRQiUW1zfCZ6m2EsIlF9RbL/rd0SrECh7KHbc7ekt'
    'H0CgrKHYCdfPRZIQKEcp9jasmiRNGigfUOwL148GeyBQ1lNsA6xaTbHuCJRDro/Ft1JiHwJkLSVec/3xihciQL6kRC1cHwi8hwBJ'
    'ko8DXN8KHkeAvO76RhA4QbHucQRGPJFib8K6pZR4GoGxiBJvwLo/UWIDAqM3Jcp1rCyHERgXa1mzcylWU4uAqKim2ADY0YISe86Y'
    'XcAFei5Lb0dAPE6J+2BHJiUOFSIQ6koocTPsyAhRYjMC4SlKhNrruXfDFQiE45R4Bvb8jBLhtQiAKdq+NDWGMmUIgItITRPstERK'
    'XFIP30UHUOLsNNh0gjKfwHebKHO5xtdOicNn8QWU2Q27NoYoMxU+K6dMuCVsu4oyl8JnuyizH/YdpFQ5fPU8pdbAvmcPUGZoFD5K'
    'S6FMzXw48DmllsNHsyl1AZxYRalWFfBN7Q5S7/i+PpVSR+GbSZQqjsKRn1Mq/D58MiSBUm3hzC2UW5APX+SnUO4W/essuRO+6EN6'
    'sE/ZQ7nqrfDBPyIk9Z9gxldSbls2PNc+mXJPpsOxf1JBizg8Fv+ACjbBufxcKtjgw2GQXM96uOA+Kqi+HZ7qF6GC3nBD+3ZU0Koj'
    'PNQtlQoOZcMVrakiuSU8M3kaVWTBHTm5VNGjAB6pvYEqeubAJb+mksVRaGD/LzbugVtiL1DJkVJ4oP4JKmkTg2umUs2KOmhXeJxq'
    'fgIXzaCacwqgWc55VPM63LQ1gWouzYBW86dTTcJr/vzZGrt+CI1ODaWiJLircBoVHZoKbV5JpKIX6+Cyd0JUFFkCTe6MUFH4Jbhu'
    'IZXdnQENsj+lsrZwX85gKhvfD64bkkxlvyuABmdRXWRZGlyV1jqBykKdocVCWjDnDrho3Xpa0BZ65PegBaGZ8+GS9m3DtOCqemhy'
    'TXdasePedLggtqkVrUi9Htr0D9OSlE5xOBQvX09Lwv/ycBQvd3UnONK5By16Azqlz6BVN5ysg031ne6nVdfGoFXLZFr2i9YbYcO+'
    'nTtoWdfJPowj5Wqe2FwIS3JGXFlDAR9Hs0MqaUfRrVV1UFRX/uYx2nFsODzQP0J7IqeTOqdBIn102eG+tCdhDzxxkvZ1Wbx0dcc4'
    'GhTv2Gnp4u60LXQPPLKTzhy66bZJeavXLfqoZYf09A4bP1q0bnXepNtuakdnzgV8LOC/JHioLJDvv1kXyILH/hhigITy4LnlYQZG'
    '6CB8sPsAA6LvFfDFuh0MhNQx8MnaZxgAV18D3xS0oO9WZMNHsST6rG0M/hpRQh8ljoXvrn+EvrmqF/wiP7PQL9w2imAYMpg+GDAG'
    'gZHxKT13awaC5J0UempbJgImWtaXnqlJKkXw9NpCj1w8EMG0OZke6DoWgRU9eQk1mzsxH0FWf3IHNepSVoegq11WQk0SswpwJqg9'
    'uZIadC3rgDNFeufPQnTXrk4xnFE+XFhE1xT9dS/OPHXlJ2rogoTDu2txhmq/+7MIHQnvmjgZZ7QpB48U0aZ2n83ehyYgNrrscA0t'
    'Sjid1LkeTUdFeZ9BuVTUc/HSqlo0QS0zL/r+ykoKVK68riyzJZq2jHlVS5bOnPHW6ZTk1EQyMTU55fRbM2YuXVI1LwOGYRiGYRiG'
    'YRiGYRiGYRiGYRja/Bcrfp+qhE9S8QAAAABJRU5ErkJggg==';

/// Speaking indication (seat_avatar_widget.dart): a pulsing green
/// glow around the face; in Star, two gold rings leaving the face.
class _SpeakingGlow extends StatefulWidget {
  const _SpeakingGlow({required this.diameter, required this.star});
  final double diameter;
  final bool star;

  @override
  State<_SpeakingGlow> createState() => _SpeakingGlowState();
}

class _SpeakingGlowState extends State<_SpeakingGlow>
    with SingleTickerProviderStateMixin {
  late final AnimationController _controller = AnimationController(
    vsync: this,
    duration: Duration(milliseconds: widget.star ? 1200 : 1000),
  )..repeat();

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final d = widget.diameter;
    return IgnorePointer(
      child: AnimatedBuilder(
        animation: _controller,
        builder: (context, _) {
          final t = _controller.value;
          if (widget.star) {
            return CustomPaint(
              size: Size(d * 1.4, d * 1.4),
              painter: _StarRingsPainter(t),
            );
          }
          final pulse = 0.5 + 0.5 * math.sin(t * math.pi * 2);
          return Container(
            width: d,
            height: d,
            decoration: BoxDecoration(
              shape: BoxShape.circle,
              boxShadow: [
                BoxShadow(
                  color:
                      Colors.greenAccent.withValues(alpha: 0.45 + 0.4 * pulse),
                  blurRadius: d * 0.3,
                  spreadRadius: 2 + 3 * pulse,
                ),
              ],
            ),
          );
        },
      ),
    );
  }
}

class _StarRingsPainter extends CustomPainter {
  const _StarRingsPainter(this.phase);
  final double phase;

  @override
  void paint(Canvas canvas, Size size) {
    final center = Offset(size.width / 2, size.height / 2);
    final base = size.width / 1.4 / 2;
    for (var i = 0; i < 2; i++) {
      final t = (phase + i * 0.5) % 1.0;
      final radius = base * (1 + 0.32 * t);
      canvas.drawCircle(
        center,
        radius,
        Paint()
          ..color = const Color(0xFFF5CE4A).withValues(alpha: 1 - t)
          ..style = PaintingStyle.stroke
          ..strokeWidth = 2,
      );
    }
  }

  @override
  bool shouldRepaint(covariant _StarRingsPainter old) => old.phase != phase;
}

class _RoleMarkPainter extends CustomPainter {
  const _RoleMarkPainter({required this.isOwner, required this.color});
  final bool isOwner;
  final Color color;

  @override
  void paint(Canvas canvas, Size size) {
    final paint = Paint()..color = color;
    final w = size.width, h = size.height;
    if (isOwner) {
      final path = Path()
        ..moveTo(w * 0.5, 0)
        ..lineTo(w, h * 0.45)
        ..lineTo(w * 0.82, h * 0.45)
        ..lineTo(w * 0.82, h)
        ..lineTo(w * 0.18, h)
        ..lineTo(w * 0.18, h * 0.45)
        ..lineTo(0, h * 0.45)
        ..close();
      canvas.drawPath(path, paint);
    } else {
      canvas.drawCircle(Offset(w * 0.5, h * 0.32), w * 0.24, paint);
      final body = Path()
        ..moveTo(w * 0.08, h)
        ..quadraticBezierTo(w * 0.5, h * 0.42, w * 0.92, h)
        ..close();
      canvas.drawPath(body, paint);
    }
  }

  @override
  bool shouldRepaint(covariant _RoleMarkPainter old) =>
      old.isOwner != isOwner || old.color != color;
}

/// A microphone glyph, slashed when muted — drawn, not a Material icon.
class _MicOffPainter extends CustomPainter {
  const _MicOffPainter(this.color, {this.slashed = true});
  final Color color;
  final bool slashed;

  @override
  void paint(Canvas canvas, Size size) {
    final w = size.width, h = size.height;
    final paint = Paint()..color = color;
    canvas.drawRRect(
      RRect.fromRectAndRadius(
        Rect.fromLTWH(w * 0.36, 0, w * 0.28, h * 0.62),
        Radius.circular(w * 0.14),
      ),
      paint,
    );
    final arc = Paint()
      ..color = color
      ..style = PaintingStyle.stroke
      ..strokeWidth = w * 0.11
      ..strokeCap = StrokeCap.round;
    canvas.drawArc(Rect.fromLTWH(w * 0.18, h * 0.18, w * 0.64, h * 0.62), 0,
        math.pi, false, arc);
    canvas.drawLine(Offset(w * 0.5, h * 0.8), Offset(w * 0.5, h), arc);
    if (slashed) {
      canvas.drawLine(
        Offset(w * 0.08, h * 0.92),
        Offset(w * 0.92, h * 0.08),
        Paint()
          ..color = color
          ..strokeWidth = w * 0.14
          ..strokeCap = StrokeCap.round,
      );
    }
  }

  @override
  bool shouldRepaint(covariant _MicOffPainter old) =>
      old.color != color || old.slashed != slashed;
}

class _CopyIconPainter extends CustomPainter {
  const _CopyIconPainter({this.color = Colors.white});
  final Color color;

  @override
  void paint(Canvas canvas, Size size) {
    final w = size.width, h = size.height;
    final paint = Paint()
      ..color = color
      ..style = PaintingStyle.stroke
      ..strokeWidth = 1.4;
    canvas.drawRRect(
      RRect.fromRectAndRadius(
          Rect.fromLTWH(w * 0.32, h * 0.32, w * 0.6, h * 0.6),
          const Radius.circular(2)),
      paint,
    );
    canvas.drawPath(
      Path()
        ..moveTo(w * 0.68, h * 0.32)
        ..lineTo(w * 0.68, h * 0.14)
        ..quadraticBezierTo(w * 0.68, h * 0.08, w * 0.62, h * 0.08)
        ..lineTo(w * 0.14, h * 0.08)
        ..quadraticBezierTo(w * 0.08, h * 0.08, w * 0.08, h * 0.14)
        ..lineTo(w * 0.08, h * 0.62)
        ..quadraticBezierTo(w * 0.08, h * 0.68, w * 0.14, h * 0.68)
        ..lineTo(w * 0.32, h * 0.68),
      paint,
    );
  }

  @override
  bool shouldRepaint(covariant _CopyIconPainter old) => old.color != color;
}

class _HeartPainter extends CustomPainter {
  const _HeartPainter(this.color);
  final Color color;

  @override
  void paint(Canvas canvas, Size size) {
    final w = size.width, h = size.height;
    final path = Path()
      ..moveTo(w * 0.5, h * 0.92)
      ..cubicTo(w * 0.05, h * 0.55, w * 0.02, h * 0.28, w * 0.2, h * 0.12)
      ..cubicTo(w * 0.36, h * 0.0, w * 0.5, h * 0.1, w * 0.5, h * 0.24)
      ..cubicTo(w * 0.5, h * 0.1, w * 0.64, h * 0.0, w * 0.8, h * 0.12)
      ..cubicTo(w * 0.98, h * 0.28, w * 0.95, h * 0.55, w * 0.5, h * 0.92)
      ..close();
    canvas.drawPath(path, Paint()..color = color);
  }

  @override
  bool shouldRepaint(covariant _HeartPainter old) => old.color != color;
}

/// The emoji face of the bottom bar, drawn white like the picture.
class _EmojiFacePainter extends CustomPainter {
  const _EmojiFacePainter();

  @override
  void paint(Canvas canvas, Size size) {
    final w = size.width, h = size.height;
    final stroke = Paint()
      ..color = Colors.white
      ..style = PaintingStyle.stroke
      ..strokeWidth = w * 0.07;
    canvas.drawCircle(Offset(w / 2, h / 2), w * 0.44, stroke);
    final fill = Paint()..color = Colors.white;
    canvas.drawCircle(Offset(w * 0.35, h * 0.4), w * 0.055, fill);
    canvas.drawCircle(Offset(w * 0.65, h * 0.4), w * 0.055, fill);
    canvas.drawArc(
      Rect.fromLTWH(w * 0.28, h * 0.34, w * 0.44, h * 0.44),
      math.pi * 0.15,
      math.pi * 0.7,
      false,
      stroke,
    );
  }

  @override
  bool shouldRepaint(covariant _EmojiFacePainter old) => false;
}

class StartPkButton extends StatelessWidget {
  const StartPkButton({super.key});

  @override
  Widget build(BuildContext context) {
    // Match the countdown's natural compact footprint without scaling the
    // original 280px button down (which made it difficult to see).
    return SizedBox(
      width: 110,
      height: 22,
      child: ClipPath(
        clipper: StartButtonShape(),
        child: DecoratedBox(
          decoration: const BoxDecoration(
            gradient: LinearGradient(
              begin: Alignment.centerLeft,
              end: Alignment.centerRight,
              colors: [Color(0xFF3A5BFF), Color(0xFF7A4DFF), Color(0xFFFF4D8D)],
            ),
          ),
          child: Stack(
            children: [
              Positioned.fill(child: CustomPaint(painter: StartButtonBorder())),
              const Center(
                child: Text('بدأ',
                    style: TextStyle(
                      color: Colors.white,
                      fontSize: 13,
                      fontWeight: FontWeight.w900,
                    )),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class StartButtonShape extends CustomClipper<Path> {
  @override
  Path getClip(Size size) {
    // Rounded double-ended arrow: the left and right frame tips point
    // outward while all transitions remain softly curved.
    final w = size.width;
    final h = size.height;
    final tip = h * 0.48;
    final radius = h * 0.12;

    return Path()
      ..moveTo(radius, 0)
      ..lineTo(w - radius, 0)
      ..quadraticBezierTo(w - radius * 0.25, 0, w - radius * 0.1, radius)
      ..quadraticBezierTo(w - tip * 0.28, h * 0.34, w, h / 2)
      ..quadraticBezierTo(
          w - tip * 0.28, h * 0.66, w - radius * 0.1, h - radius)
      ..quadraticBezierTo(w - radius * 0.25, h, w - radius, h)
      ..lineTo(radius, h)
      ..quadraticBezierTo(radius * 0.25, h, radius * 0.1, h - radius)
      ..quadraticBezierTo(tip * 0.28, h * 0.66, 0, h / 2)
      ..quadraticBezierTo(tip * 0.28, h * 0.34, radius * 0.1, radius)
      ..quadraticBezierTo(radius * 0.25, 0, radius, 0)
      ..close();
  }

  @override
  bool shouldReclip(covariant CustomClipper<Path> oldClipper) => false;
}

class StartButtonBorder extends CustomPainter {
  @override
  void paint(Canvas canvas, Size size) {
    final path = StartButtonShape().getClip(size);
    canvas.drawPath(
        path,
        Paint()
          ..color = Colors.white.withValues(alpha: 0.6)
          ..style = PaintingStyle.stroke
          ..strokeWidth = 2.5);
    final innerPath =
        StartButtonShape().getClip(Size(size.width - 6, size.height - 6));
    canvas.save();
    canvas.translate(3, 3);
    canvas.drawPath(
        innerPath,
        Paint()
          ..color = Colors.white.withValues(alpha: 0.25)
          ..style = PaintingStyle.stroke
          ..strokeWidth = 1.5);
    canvas.restore();
  }

  @override
  bool shouldRepaint(covariant CustomPainter oldDelegate) => false;
}

class PkTimerFrame extends CustomClipper<Path> {
  @override
  Path getClip(Size size) {
    final path = Path();
    final w = size.width;
    final h = size.height;

    // Large capsule-like rounding across both lower corners.
    path.moveTo(w * 0.18, h);
    path.lineTo(w * 0.82, h);
    path.cubicTo(
      w * 0.94,
      h,
      w * 0.98,
      h * 0.85,
      w * 0.97,
      h * 0.25,
    );
    // Double the previous extension: extend 30% beyond each side, preserving the edge shape.
    path.quadraticBezierTo(w, 0, w * 1.30, 0);
    path.lineTo(w * -0.30, 0);
    path.quadraticBezierTo(0, 0, w * 0.03, h * 0.25);
    path.cubicTo(
      w * 0.03,
      h * 0.85,
      w * 0.06,
      h,
      w * 0.18,
      h,
    );
    path.close();
    return path;
  }

  @override
  bool shouldReclip(covariant CustomClipper<Path> oldClipper) => false;
}

class _SendArrowPainter extends CustomPainter {
  const _SendArrowPainter(this.color);
  final Color color;

  @override
  void paint(Canvas canvas, Size size) {
    final w = size.width, h = size.height;
    final path = Path()
      ..moveTo(0, h * 0.5)
      ..lineTo(w, 0)
      ..lineTo(w * 0.72, h)
      ..lineTo(w * 0.52, h * 0.62)
      ..close();
    canvas.drawPath(path, Paint()..color = color);
  }

  @override
  bool shouldRepaint(covariant _SendArrowPainter old) => old.color != color;
}
