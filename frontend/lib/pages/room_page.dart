import 'dart:async';
import '../widgets/centered_notification.dart';
import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:provider/provider.dart';
import 'package:http/http.dart' as http;
import 'package:shared_preferences/shared_preferences.dart';
import 'package:image_picker/image_picker.dart';
import 'package:web_socket_channel/web_socket_channel.dart';
import 'package:happy_live/models/message.dart';
import 'package:happy_live/models/seat_state.dart';
import 'package:happy_live/pages/voice_room_design_preview.dart';
import 'package:happy_live/services/agora_room_bridge.dart';
import 'package:happy_live/services/room_seat_socket.dart';
import 'package:happy_live/pages/wallet_page.dart';
import 'package:happy_live/widgets/room_gift_sheet.dart';
import '../mall/mall_page.dart';
import 'package:flutter_svga/flutter_svga.dart';
import 'package:gif_view/gif_view.dart';
import 'package:happy_live/widgets/happy_network_image.dart';
import 'package:audioplayers/audioplayers.dart';
import '../room_tools/room_tools_controller.dart';
import '../word_filter/word_filter.dart';
import '../room_tools/room_tools_models.dart';
import '../room_tools/room_tools_api.dart';
import '../room_tools/room_tools_sheet.dart';
import '../room_tools/room_tools_media_sheet.dart';
import '../room_settings/room_settings_controller.dart';
import '../room_settings/my_workers_api.dart';
import '../room_settings/pages/room_settings_page.dart';
import '../widgets/mic_count_sheet.dart';
import '../models/mic_layout.dart';
import '../games/chicken_road/chicken_road_launcher.dart';
import '../games/crash_rocket/crash_rocket_launcher.dart';
import '../games/penalty_nations/penalty_nations_launcher.dart';
import '../games/food_wheel/food_wheel_game.dart';
import '../games/food_wheel/wheel_api_http.dart';
import '../cannon/cannon_service.dart';
import '../cannon/cannon_sheet.dart';
import '../pk/pk_sheet.dart';
import '../theme/app_themes.dart';
import '../room_interactions/room_interactions.dart';
import '../room_interactions/room_interaction_result.dart';
import '../music/music_room.dart';
import '../room_emoji/room_emoji.dart';

class RoomPage extends StatefulWidget {
  const RoomPage({super.key, required this.room, required this.accessToken});

  final Map<String, dynamic> room;
  final String accessToken;

  @override
  State<RoomPage> createState() => _RoomPageState();
}

class _RoomPageState extends State<RoomPage> {
  // PinnedColors.gold of the TGParty pack — the gold its room
  // system lines and mentions are written in. No invented gold,
  // purple or surface colours remain in this file; sheets use the
  // pack's sheet colour (black 85%) and lines its grey 25%.
  static const _gold = Color(0xFFF0D060);
  static const _sheet = Color(0xD90A0A0F);
  static const _lineGrey = Color(0x40D9D9D9);
  static const String _apiBase = 'https://happy-live-api.taher616270.workers.dev/api/v1';
  // Short-lived in-memory room snapshots make recently visited rooms appear immediately.
  // The authenticated seat response is scoped to this session and is always refreshed from the API.
  static final Map<String, Map<String, dynamic>> _roomPreviewCache = <String, Map<String, dynamic>>{};
  static const Duration _roomPreviewCacheTtl = Duration(seconds: 15);
  // Persistent country fallback keeps speaker flags visible during temporary
  // network loss or incomplete realtime seat snapshots.
  static const String _countryNameCacheKey = 'happy_live_country_name_cache_v1';
  final Map<String, String> _countryNameCache = <String, String>{};
  bool _countryNameCacheLoaded = false;

  Timer? _refreshTimer;
  Timer? _volumeTimer;
  Map<int, double> _speakerLevels = <int, double>{};
  final Map<int, DateTime> _speakerLastHeardAt = <int, DateTime>{};
  final Map<int, Timer> _hideTimers = <int, Timer>{};
  final Set<int> speaking = <int>{};
  WebSocketChannel? _chatChannel;
  StreamSubscription<dynamic>? _chatSubscription;
  Timer? _chatReconnectTimer;
  Timer? _chatFallbackTimer;
  bool _chatSessionActive = false;
  bool _chatStarting = false;
  bool _chatConnecting = false;
  bool _chatSocketConnected = false;
  bool _chatSending = false;
  bool _chatImageUploading = false;
  bool _chatHistoryLoading = false;
  int _chatReconnectAttempts = 0;
  final Set<String> _messageIds = <String>{};
  final TextEditingController _messageController = TextEditingController();
  final FocusNode _roomChatFocusNode = FocusNode();
  final List<Message> _messages = [];
  /// Level badges / bubble picture the server attached to a chat
  /// message, by message id (the Message model carries none).
  final Map<String, _RoomMessageIdentity> _messageIdentities = {};
  final GlobalKey<AnimatedListState> _roomAnimatedListKey = GlobalKey<AnimatedListState>();
  final ScrollController _roomMessagesController = ScrollController();
  DateTime _lastLocalMessageAt = DateTime.fromMillisecondsSinceEpoch(0);
  late String _roomAnnouncement;
  // The room intro the owner wrote (room_description) and the room rank
  // figure (giftPrice) of the file's header, from the seats snapshot.
  String _roomDescription = '';
  String _roomGiftPrice = '';
  DateTime _lastHeartbeat = DateTime.fromMillisecondsSinceEpoch(0);
  bool _isLoading = true;
  bool _roomDataReady = false;
  bool _isRefreshing = false;
  bool _refreshSeatsQueued = false;
  bool _isMinimized = false;
  bool _showRoomActions = false;
  bool _isClosingRoom = false;
  Offset _miniOffset = const Offset(18, 170);
  OverlayEntry? _miniOverlayEntry;
  Route<dynamic>? _roomRoute;
  bool _isChangingSeat = false;
  final Set<int> _pendingSeatNumbers = <int>{};
  final Map<int, int> _seatModerationRevision = <int, int>{};
  // Prevent overlapping lock/unlock writes for the same microphone.
  final Set<int> _pendingSeatLockRequests = <int>{};
  final Map<int, bool> _pendingSeatLockValues = <int, bool>{};
  final Map<int, Stopwatch> _seatMoveTimers = <int, Stopwatch>{};
  final SeatStateStore _seatStateStore = SeatStateStore();
  RoomSeatSocket? _seatSocket;
  // Music 1.0.21 shared player + Emoji 1.1.38 seat overlay state.
  late final MusicRoomController _musicController = MusicRoomController(
    myUserId: '',
    broadcast: (payload) => _seatSocket?.send(payload),
  );
  bool _agoraSyncInProgress = false;
  bool? _agoraDesiredPublish;
  bool? _agoraJoinedPublish;
  bool _voiceEnabled = true;
  bool _amRoomOwner = false;
  bool _amRoomModerator = false;
  bool _selfMicMuted = false;
  bool _speakerMuted = false;
  bool _chatTabsEnabled = false;
  int _commentTab = 0; // 0 الكل، 1 الدردشة، 2 الألعاب، 3 الهدايا
  bool _isBannedFromRoom = false;
  String? _loadError;
  int? _mySeat;
  String _ownerName = 'صاحب الغرفة';
  String _ownerId = '';
  String _ownerAvatarUrl = '';
  String _roomCoverUrl = '';
  String _ownerCountryName = '';
  List<Map<String, dynamic>> _seats = [];
  List<Map<String, dynamic>> _audienceUsers = [];
  int _audienceCount = 0;
  Map<String, dynamic>? _activeRoomGift;
  Timer? _roomGiftOverlayTimer;
  int _roomGiftOverlayNonce = 0;
  bool _giftAudioUnlocked = false;
  final AudioPlayer _giftAudioPlayer = AudioPlayer();
  int _roomLevel = 1;
  int _roomExperienceLevel = 1;
  int _roomExperienceExp = 0;
  int _roomExperienceNextLevelExp = 3300000;
  int _roomDailyExperienceExp = 0;
  int _micCount = 0;
  String _micLayoutId = '';
  Map<String, dynamic>? _roomCounter;
  Map<String, int> _roomGiftScores = <String, int>{};
  bool _roomBattleTeamMode = false;
  bool _roomBattleActive = false;
  bool _pkVisualMode = false;
  bool _pkStarted = false;
  int _pkDurationMinutes = 5;
  int _pkDefaultDurationMinutes = 5;
  int _pkBlueScore = 0;
  int _pkRedScore = 0;
  Map<String, int> _pkUserScores = <String, int>{};
  DateTime? _pkEndsAt;
  Timer? _pkTicker;
  Timer? _pkStartCountdownTimer;
  bool _pkStartingCountdown = false;
  int _pkNowMs = DateTime.now().millisecondsSinceEpoch;
  bool _pkActionBusy = false;
  bool _pkEnabled = true;
  String _pkChallengeTitle = 'تحدي PK';
  String _pkSquareMediaUrl = '';
  String _pkSquareMediaType = '';
  bool _pkShowChallengeTitle = true;
  bool _pkShowStartText = true;
  bool _pkShowTimer = true;
  String _pkStartMediaUrl = '';
  String _pkStartMediaType = '';
  int _pkStartShowDurationSeconds = 3;
  double _pkStartHideDurationSeconds = 0.5;
  bool _pkStartHiding = false;
  double _pkSquareRadius = 26;
  double _pkSquareWidthPercent = 100;
  double _pkSquareHeight = 284;
  double _pkMediaOpacity = 0.85;
  String _normalMicBorderColor = '#FFFFFF';
  double _normalMicBorderWidth = 1.5;
  String _normalMicFillColor = '#FFFFFF';
  double _normalMicFillOpacity = 0.14;
  String _pkMicBorderColor = '#FFFFFF';
  double _pkMicBorderWidth = 2.4;
  String _pkMicFillColor = '#FFFFFF';
  double _pkMicFillOpacity = 0.12;
  String _pkBlueMicBorderColor = '#258BFF';
  String _pkRedMicBorderColor = '#FF4B5C';
  String _micStyleSvgaUrl = '';
  String _micChairSvgaUrl = '';
  String _micLockSvgaUrl = '';
  double _micCircleScale = 100;
  double _micChairScale = 100;
  double _micLockScale = 100;
  double _micCircleClarity = 100;
  double _micChairClarity = 100;
  double _micLockClarity = 100;
  double _micCircleOpacity = 100;
  double _micChairOpacity = 100;
  double _micLockOpacity = 100;
  List<int> _pkDurationOptions = <int>[5, 15, 30, 120];
  Timer? _roomCounterTicker;
  int _roomCounterNow = 0;

  String get _roomId => (widget.room['id'] ?? '').toString();
  String get _roomName => (widget.room['name'] ?? 'غرفة صوتية').toString();
  String get _roomCode => (widget.room['roomCode'] ?? '').toString();
  String? get _imageUrl {
    final value = widget.room['imageUrl']?.toString();
    return value != null && value.startsWith('https://') ? value : null;
  }

  Uri get _seatsUri => Uri.parse('$_apiBase/rooms/${Uri.encodeComponent(_roomId)}/seats');
  Uri get _chatSessionUri => Uri.parse('$_apiBase/rooms/${Uri.encodeComponent(_roomId)}/chat-session');
  Uri get _messagesUri => Uri.parse('$_apiBase/rooms/${Uri.encodeComponent(_roomId)}/messages');
  Uri get _announcementUri => Uri.parse('$_apiBase/rooms/${Uri.encodeComponent(_roomId)}/announcement');
  Uri get _moderationUri => Uri.parse('$_apiBase/rooms/${Uri.encodeComponent(_roomId)}/moderation');
  Uri get _roomBattleUri => Uri.parse('$_apiBase/rooms/${Uri.encodeComponent(_roomId)}/battle');
  Uri get _chatStreamUri {
    final base = Uri.parse(_apiBase);
    return base.replace(
      scheme: base.scheme == 'https' ? 'wss' : 'ws',
      path: '${base.path}/rooms/${Uri.encodeComponent(_roomId)}/chat-stream',
      query: null,
      fragment: null,
    );
  }
  Map<String, String> get _headers => {
    'Authorization': 'Bearer ${widget.accessToken}',
    'Content-Type': 'application/json',
  };

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _roomRoute ??= ModalRoute.of(context);
  }

  @override
  void initState() {
    super.initState();
    _roomAnnouncement = (widget.room['announcement'] ?? '').toString();
    _roomDescription = (widget.room['description'] ?? '').toString();
    _roomGiftPrice = (widget.room['giftPrice'] ?? '').toString();
    _chatTabsEnabled = widget.room['chatTabsEnabled'] == true || widget.room['chat_tabs_enabled'] == 1;
    _roomCoverUrl = (widget.room['imageUrl'] ?? widget.room['image_url'] ?? widget.room['coverUrl'] ?? widget.room['cover_url'] ?? '').toString();
    _restoreRoomPreviewCache();
    unawaited(_musicController.init());
    unawaited(_restoreCountryNameCache());

    // Let Flutter paint the room immediately from the room card data first.
    // Network work starts after the first frame and never blocks the room UI.
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      unawaited(_refreshSeats());
      unawaited(_startRoomChat());
      unawaited(_connectRoomSeatSocket());
      unawaited(_loadInitialPkState());
      unawaited(_joinAgora(publish: false));
    });
    _refreshTimer = Timer.periodic(const Duration(seconds: 5), (_) {
      unawaited(_refreshSeats());
      unawaited(_sendHeartbeat());
    });
    _volumeTimer = Timer.periodic(const Duration(milliseconds: 160), (_) {
      unawaited(_refreshAudioLevels());
    });
  }

  Future<void> _restoreCountryNameCache() async {
    try {
      final prefs = await SharedPreferences.getInstance();
      final raw = prefs.getString(_countryNameCacheKey);
      if (raw != null && raw.isNotEmpty) {
        final decoded = jsonDecode(raw);
        if (decoded is Map) {
          decoded.forEach((key, value) {
            final userId = key.toString().trim();
            final countryName = value?.toString().trim() ?? '';
            if (userId.isNotEmpty && countryName.isNotEmpty) {
              _countryNameCache[userId] = countryName;
            }
          });
        }
      }
    } catch (_) {
      // Cache is best-effort; room functionality must not depend on it.
    } finally {
      _countryNameCacheLoaded = true;
    }
    if (!mounted || _seats.isEmpty || _countryNameCache.isEmpty) return;
    var changed = false;
    final restored = _seats.map((seat) {
      final next = Map<String, dynamic>.from(seat);
      final userId = (next['userId'] ?? '').toString();
      if ((next['countryName'] ?? '').toString().trim().isEmpty &&
          (_countryNameCache[userId] ?? '').isNotEmpty) {
        next['countryName'] = _countryNameCache[userId];
        changed = true;
      }
      return next;
    }).toList();
    if (changed) setState(() => _seats = restored);
  }

  void _rememberCountryNames(List<Map<String, dynamic>> seats) {
    var changed = false;
    for (final seat in seats) {
      final userId = (seat['userId'] ?? '').toString().trim();
      final countryName = (seat['countryName'] ?? seat['country_name'] ?? '').toString().trim();
      if (userId.isEmpty || countryName.isEmpty) continue;
      if (_countryNameCache[userId] != countryName) {
        _countryNameCache[userId] = countryName;
        changed = true;
      }
    }
    if (changed) unawaited(_persistCountryNameCache());
  }

  Future<void> _persistCountryNameCache() async {
    if (!_countryNameCacheLoaded) return;
    try {
      final prefs = await SharedPreferences.getInstance();
      await prefs.setString(_countryNameCacheKey, jsonEncode(_countryNameCache));
    } catch (_) {
      // A failed local write must never interrupt room updates.
    }
  }

  Future<void> _connectRoomSeatSocket() async {
    if (_roomId.isEmpty || widget.accessToken.isEmpty || _seatSocket != null) return;
    final socket = RoomSeatSocket(
      apiBase: _apiBase,
      roomId: _roomId,
      accessToken: widget.accessToken,
      onEvent: _handleSeatSocketEvent,
    );
    _seatSocket = socket;
    await socket.connect();
  }

  void _handleSeatSocketEvent(Map<String, dynamic> event) {
    if (!mounted) return;
    final type = event['type']?.toString();
    if (type == 'seat_invitation') {
      unawaited(_showSeatInvitation(event));
      return;
    }
    if (type == 'seat_invitation_sent') {
      final targetName = (event['targetName'] ?? 'المستخدم').toString();
      _showMessage('تم إرسال دعوة المايك إلى $targetName');
      return;
    }
    if (type == 'seat_invitation_error') {
      final message = switch (event['code']) {
        'permission_denied' => 'لا تملك صلاحية دعوة المستخدمين إلى المايك',
        'target_not_in_room' => 'المستخدم لم يعد موجودًا في الغرفة',
        'target_already_on_mic' => 'المستخدم على المايك بالفعل',
        'seat_occupied' => 'هذا المايك أصبح مشغولًا',
        'seat_locked' => 'هذا المايك مقفل',
        'voice_disabled' => 'خدمة الصوت متوقفة حاليًا',
        'mic_restricted' => 'سياسة الغرفة لا تسمح بدعوة هذا المستخدم',
        _ => 'تعذر إرسال دعوة المايك',
      };
      _showMessage(message);
      return;
    }
    if (type == 'musicSync' || type == 'playMusicForOneUser' ||
        type == 'destroyMusic') {
      _musicController.myUserId = _seatStateStore.currentUserId;
      unawaited(_musicController.applyRemote(event));
      return;
    }
    if (type == 'showEmojie') {
      final senderId = (event['id_user'] ?? '').toString();
      EmojieController.showingEmojie(
        senderId,
        RoomEmojiData(
          id: (event['id'] as num?)?.toInt() ?? 0,
          emoji: (event['emoji'] ?? '').toString(),
          tLength: (event['t_length'] as num?)?.toInt() ?? 0,
          type: (event['emoji_type'] ?? event['type'] ?? 'webp').toString(),
        ),
      );
      return;
    }
    if (type == 'room_gift') {
      _showRoomGiftOverlay(event);
      return;
    }
    if (type == 'room_battle') {
      _applyPkBattleState(event);
      return;
    }
    if (type == 'room_battle_score') {
      _applyPkBattleScores(event);
      return;
    }
    if (type == 'room_counter') {
      final rawCounter = event['counter'];
      _roomCounterTicker?.cancel();
      final nextCounter = rawCounter is Map ? Map<String, dynamic>.from(rawCounter) : null;
      final rawScores = nextCounter?['scores'];
      final nextScores = <String, int>{};
      if (rawScores is Map) {
        rawScores.forEach((key, value) {
          final score = value is num ? value.toInt() : int.tryParse(value?.toString() ?? '');
          if (score != null && score >= 0) nextScores[key.toString()] = score;
        });
      }
      setState(() {
        _roomCounter = nextCounter;
        _roomGiftScores = nextScores;
        _roomCounterNow = DateTime.now().millisecondsSinceEpoch;
      });
      if (_roomCounter != null) {
        _roomCounterTicker = Timer.periodic(const Duration(seconds: 1), (_) {
          if (mounted) setState(() => _roomCounterNow = DateTime.now().millisecondsSinceEpoch);
        });
      }
      return;
    }
    if (type == 'room_counter_history') {
      final records = event['records'] is List
          ? (event['records'] as List).whereType<Map>().map((item) => Map<String, dynamic>.from(item)).toList()
          : <Map<String, dynamic>>[];
      _showRoomCounterHistory(records);
      return;
    }
    if (type == 'room_counter_error') {
      _showMessage(event['code'] == 'counter_already_active' ? 'العداد يعمل بالفعل' : 'تعذر تشغيل العداد، تحقق من المدة المحددة');
      return;
    }
    final rawSeats = event['seats'];
    var seats = rawSeats is List ? rawSeats : const <dynamic>[];
    final socketSeatControls = event['seatControls'] is Map
        ? Map<String, dynamic>.from(event['seatControls'] as Map)
        : null;
    if (socketSeatControls != null) {
      final byNumber = <int, Map<String, dynamic>>{
        for (final raw in seats)
          if (raw is Map && raw['seatNumber'] is num)
            (raw['seatNumber'] as num).toInt(): Map<String, dynamic>.from(raw),
      };
      seats = List<dynamic>.generate(_micCount, (index) {
        final number = index + 1;
        final seat = byNumber[number] ?? <String, dynamic>{
          'seatNumber': number,
          'userId': '',
          'isMuted': false,
          'isLocked': false,
          'isMe': false,
        };
        final control = socketSeatControls[number.toString()];
        if (control is Map) {
          seat['isLocked'] = control['isLocked'] == true;
          seat['isMuted'] = seat['isMuted'] == true || control['isMuted'] == true;
        }
        return seat;
      });
    }

    if (type == 'seat_snapshot') {
      _seatMoveTimers.clear();
      _applyRealtimeSeatSnapshot(
        seats,
        mySeat: event['mySeat'] is num ? (event['mySeat'] as num).toInt() : null,
        seatControls: event['seatControls'] is Map ? Map<String, dynamic>.from(event['seatControls'] as Map) : null,
        reconcilePending: true,
      );
      return;
    }
    if (type == 'seat_updated') {
      _applyRealtimeSeatSnapshot(
        seats,
        seatControls: event['seatControls'] is Map ? Map<String, dynamic>.from(event['seatControls'] as Map) : null,
      );
      return;
    }

    if (type == 'ack') {
      final version = event['version'];
      if (version is! num) return;
      final moveVersion = version.toInt();
      final moveTimer = _seatMoveTimers.remove(moveVersion);
      if (moveTimer != null) {
        debugPrint('[SeatLatency] server_ack_ms=${(moveTimer.elapsedMicroseconds / 1000).toStringAsFixed(2)} version=$moveVersion');
      }
      final accepted = event['ok'] == true;
      final isLatest = _seatStateStore.isLatest(moveVersion);
      _seatStateStore.resolveMove(
        version: moveVersion,
        accepted: accepted,
        serverSeats: seats,
        serverMySeat: event['mySeat'] is num ? (event['mySeat'] as num).toInt() : null,
      );
      if (isLatest) {
        _applyRealtimeSeatSnapshot(
          seats,
          mySeat: event['mySeat'] is num ? (event['mySeat'] as num).toInt() : null,
          updateStore: false,
        );
        if (!accepted && event['code'] == 'seat_occupied') {
          _showMessage('هذا المايك مشغول، اختر مايكًا آخر');
        } else if (!accepted && event['code'] == 'mic_restricted') {
          _showMessage('استخدام المايك متاح للمالك والمشرفين فقط');
        } else if (!accepted && event['code'] == 'seat_locked') {
          _showMessage('هذا المايك مقفل');
        } else if (!accepted) {
          _showMessage('تعذر تغيير المايك، تمت استعادة المقعد السابق');
        }
      }
      return;
    }

    if (type == 'socket_unavailable') {
      // The optimistic avatar remains visible while the socket reconnects.
      return;
    }
  }

  void _applyRealtimeSeatSnapshot(
    List<dynamic> rawSeats, {
    int? mySeat,
    Map<String, dynamic>? seatControls,
    bool updateStore = true,
    bool reconcilePending = false,
  }) {
    if (seatControls != null) {
      final byNumber = <int, Map<String, dynamic>>{
        for (final raw in rawSeats)
          if (raw is Map && raw['seatNumber'] is num)
            (raw['seatNumber'] as num).toInt(): Map<String, dynamic>.from(raw),
      };
      rawSeats = List<dynamic>.generate(_micCount, (index) {
        final number = index + 1;
        final seat = byNumber[number] ?? <String, dynamic>{
          'seatNumber': number,
          'userId': '',
          'isMuted': false,
          'isLocked': false,
          'isMe': false,
        };
        final control = seatControls[number.toString()];
        if (control is Map) {
          seat['isLocked'] = control['isLocked'] == true;
          seat['isMuted'] = seat['isMuted'] == true || control['isMuted'] == true;
        }
        return seat;
      });
    }
    final previousSeatsByUserId = <String, Map<String, dynamic>>{
      for (final previous in _seats)
        if ((previous['userId'] ?? '').toString().isNotEmpty)
          (previous['userId'] ?? '').toString(): previous,
    };
    final normalizedByUser = <String, Map<String, dynamic>>{};
    final normalizedEmptySeats = <Map<String, dynamic>>[];
    for (final item in rawSeats.whereType<Map>()) {
      final seat = Map<String, dynamic>.from(item);
      final userId = (seat['userId'] ?? '').toString();
      final previous = previousSeatsByUserId[userId];
      // Keep the latest DB-backed country while realtime seat events update mic state.
      if ((seat['countryName'] ?? '').toString().trim().isEmpty &&
          (previous?['countryName'] ?? '').toString().trim().isNotEmpty) {
        seat['countryName'] = previous!['countryName'];
      }
      if ((seat['countryName'] ?? '').toString().trim().isEmpty &&
          (_countryNameCache[userId] ?? '').isNotEmpty) {
        seat['countryName'] = _countryNameCache[userId];
      }
      seat['isMe'] = userId.isNotEmpty &&
          userId == _seatStateStore.currentUserId;
      if (userId.isEmpty) {
        normalizedEmptySeats.add(seat);
        continue;
      }
      final existing = normalizedByUser[userId];
      final seatNumber = seat['seatNumber'];
      final existingNumber = existing?['seatNumber'];
      final isPreferred = (mySeat != null && seatNumber is num && seatNumber.toInt() == mySeat) || seat['isMe'] == true;
      final existingPreferred = existing != null &&
          ((mySeat != null && existingNumber is num && existingNumber.toInt() == mySeat) || existing['isMe'] == true);
      if (existing == null || (isPreferred && !existingPreferred)) {
        normalizedByUser[userId] = seat;
      }
    }
    final normalized = <Map<String, dynamic>>[
      ...normalizedByUser.values,
      ...normalizedEmptySeats,
    ]..sort((a, b) => ((a['seatNumber'] as num?)?.toInt() ?? 0)
        .compareTo((b['seatNumber'] as num?)?.toInt() ?? 0));
    // Keep an optimistic lock state stable while HTTP/socket/periodic snapshots
    // are still catching up with the server write.
    for (final seat in normalized) {
      final number = (seat['seatNumber'] as num?)?.toInt();
      final pendingLock = number == null ? null : _pendingSeatLockValues[number];
      if (pendingLock != null) {
        seat['isLocked'] = pendingLock;
        seat['locked'] = pendingLock;
      }
    }
    _rememberCountryNames(normalized);
    final mine = normalized.where((seat) => seat['isMe'] == true).toList();
    final nextMySeat = mySeat ?? (mine.isEmpty ? null : (mine.first['seatNumber'] as num).toInt());
    final hasPendingLocalMove = updateStore && !reconcilePending && _seatStateStore.hasPendingMoves;
    final effectiveMySeat = hasPendingLocalMove ? _seatStateStore.mySeat : nextMySeat;
    final previousMySeat = _mySeat;
    final mySeatEntries = normalized.where((seat) => seat['isMe'] == true).toList();
    final nextRealtimeMuted = mySeatEntries.isNotEmpty && mySeatEntries.first['isMuted'] == true;
    final realtimeMuteChanged = !hasPendingLocalMove && mySeatEntries.isNotEmpty && _selfMicMuted != nextRealtimeMuted;
    if (updateStore) {
      if (reconcilePending) {
        _seatStateStore.reconcileSnapshot(normalized, mySeat: nextMySeat);
      } else if (_seatStateStore.hasPendingMoves) {
        _seatStateStore.applyRemoteSnapshotPreservingPending(normalized);
      } else {
        _seatStateStore.applySnapshot(normalized, mySeat: nextMySeat);
      }
    }
    if (mounted) {
      setState(() {
        _seats = normalized;
        _mySeat = effectiveMySeat;
        if (!hasPendingLocalMove && mySeatEntries.isNotEmpty) _selfMicMuted = nextRealtimeMuted;
      });
    } else {
      _seats = normalized;
      _mySeat = effectiveMySeat;
    }
    if (realtimeMuteChanged) {
      if (nextRealtimeMuted) unawaited(AgoraRoomBridge.setMuted(true));
      unawaited(_joinAgora(publish: nextMySeat != null && !nextRealtimeMuted));
    } else if (previousMySeat == null && effectiveMySeat != null) {
      unawaited(_joinAgora(publish: true));
    } else if (previousMySeat != null && effectiveMySeat == null) {
      unawaited(_joinAgora(publish: false));
    }
  }

  @override
  void dispose() {
    unawaited(AgoraRoomBridge.leave());
    _miniOverlayEntry?.remove();
    _miniOverlayEntry = null;
    _roomGiftOverlayTimer?.cancel();
    _roomCounterTicker?.cancel();
    _pkTicker?.cancel();
    _pkStartCountdownTimer?.cancel();
    unawaited(_giftAudioPlayer.dispose());
    _refreshTimer?.cancel();
    _volumeTimer?.cancel();
    for (final timer in _hideTimers.values) {
      timer.cancel();
    }
    _hideTimers.clear();
    speaking.clear();
    _chatReconnectTimer?.cancel();
    _chatFallbackTimer?.cancel();
    _chatSubscription?.cancel();
    _chatChannel?.sink.close();
    unawaited(_musicController.destroy());
    _musicController.dispose();
    EmojieController.reset();
    unawaited(_seatSocket?.dispose());
    _seatStateStore.dispose();
    _seatMoveTimers.clear();
    _chatSocketConnected = false;
    if (_chatSessionActive) {
      _chatSessionActive = false;
      http.post(
        _chatSessionUri,
        headers: _headers,
        body: jsonEncode({'action': 'leave'}),
      ).timeout(const Duration(seconds: 4)).catchError((_) => http.Response('', 500));
    }
    _messageController.dispose();
    _roomChatFocusNode.dispose();
    _roomMessagesController.dispose();
    if (_mySeat != null) {
      // Best-effort release; the server-side lease also expires automatically.
      http.post(_seatsUri, headers: _headers, body: jsonEncode({'seatNumber': null}))
          .timeout(const Duration(seconds: 4)).catchError((_) => http.Response('', 500));
    }
    super.dispose();
  }

  Future<void> _showSeatInvitation(Map<String, dynamic> event) async {
    final seatNumber = int.tryParse((event['seatNumber'] ?? '').toString());
    final inviterName = (event['fromName'] ?? 'صاحب الغرفة').toString();
    if (seatNumber == null || seatNumber < 1 || seatNumber > 24 || _mySeat != null) return;
    final accepted = await showDialog<bool>(
      context: context,
      barrierDismissible: true,
      builder: (dialogContext) => Directionality(
        textDirection: TextDirection.rtl,
        child: AlertDialog(
          backgroundColor: _sheet,
          title: const Text('دعوة للصعود إلى المايك', style: TextStyle(color: Colors.white, fontWeight: FontWeight.w900)),
          content: Text('$inviterName دعاك للصعود إلى المايك رقم $seatNumber. هل تريد الانضمام؟',
            style: const TextStyle(color: Colors.white70, height: 1.5)),
          actions: [
            TextButton(
              onPressed: () => Navigator.of(dialogContext).pop(false),
              child: const Text('رفض', style: TextStyle(color: Colors.white70)),
            ),
            FilledButton(
              style: FilledButton.styleFrom(backgroundColor: Colors.white, foregroundColor: Colors.black),
              onPressed: () => Navigator.of(dialogContext).pop(true),
              child: const Text('قبول الدعوة', style: TextStyle(fontWeight: FontWeight.w900)),
            ),
          ],
        ),
      ),
    );
    if (accepted == true && mounted) {
      await _selectSeat(seatNumber);
    }
  }

  Future<bool> _inviteUserToSeat(int seatNumber, Map<String, dynamic> target) async {
    if (!_isRoomOwner && !_amRoomModerator) {
      _showMessage('لا تملك صلاحية دعوة المستخدمين إلى المايك');
      return false;
    }
    final targetUserId = (target['userId'] ?? target['id'] ?? '').toString().trim();
    if (targetUserId.isEmpty || targetUserId == _seatStateStore.currentUserId) {
      _showMessage('تعذر تحديد المستخدم المطلوب');
      return false;
    }
    final socket = _seatSocket;
    if (socket == null || !socket.isConnected) {
      _showMessage('انتظر اتصال الغرفة ثم أعد إرسال الدعوة');
      return false;
    }
    return socket.send({
      'type': 'invite_to_seat',
      'targetUserId': targetUserId,
      'seatNumber': seatNumber,
    });
  }

  Future<void> _refreshSeats() async {
    if (_roomId.isEmpty || widget.accessToken.isEmpty) {
      if (mounted) setState(() { _isLoading = false; _loadError = 'بيانات الغرفة أو جلسة الدخول غير مكتملة'; });
      return;
    }
    if (_isRefreshing) {
      _refreshSeatsQueued = true;
      return;
    }
    _isRefreshing = true;
    try {
      final response = await http.get(_seatsUri, headers: _headers).timeout(const Duration(seconds: 8));
      final data = jsonDecode(response.body);
      if (response.statusCode == 403 && data is Map && data['error'] == 'room_kicked') {
        if (mounted) {
          _showMessage('تم طردك من الغرفة');
          await Future<void>.delayed(const Duration(milliseconds: 250));
          if (mounted) Navigator.of(context).maybePop();
        }
        return;
      }
      if (response.statusCode != 200 || data is! Map<String, dynamic> || data['ok'] != true) {
        if (mounted && _isLoading) setState(() { _isLoading = false; _loadError = response.statusCode == 401 ? 'انتهت جلسة الدخول، سجّل الدخول مجددًا' : 'تعذر تحميل مقاعد الغرفة'; });
        return;
      }
      _applySeatData(data);
    } catch (_) {
      if (!mounted) return;
      if (_isLoading) setState(() { _isLoading = false; _loadError = 'تعذر الاتصال بالغرفة، تحقق من الإنترنت'; });
    } finally {
      _isRefreshing = false;
      if (_refreshSeatsQueued && mounted) {
        _refreshSeatsQueued = false;
        scheduleMicrotask(() => _refreshSeats());
      }
    }
  }

  String get _roomCacheKey => '$_roomId:${widget.accessToken}';

  void _restoreRoomPreviewCache() {
    final cached = _roomPreviewCache[_roomCacheKey];
    if (cached == null) return;
    final savedAt = cached['savedAt'];
    if (savedAt is! DateTime || DateTime.now().difference(savedAt) > _roomPreviewCacheTtl) {
      _roomPreviewCache.remove(_roomCacheKey);
      return;
    }
    final cachedSeats = cached['seats'];
    final cachedAudience = cached['audienceUsers'];
    _seats = cachedSeats is List
        ? cachedSeats.whereType<Map>().map((item) => Map<String, dynamic>.from(item)).toList()
        : <Map<String, dynamic>>[];
    _audienceUsers = cachedAudience is List
        ? cachedAudience.whereType<Map>().map((item) => Map<String, dynamic>.from(item)).toList()
        : <Map<String, dynamic>>[];
    final mySeatEntries = _seats.where((seat) => seat['isMe'] == true).toList();
    _mySeat = mySeatEntries.isEmpty || mySeatEntries.first['seatNumber'] is! num
        ? null
        : (mySeatEntries.first['seatNumber'] as num).toInt();
    if (mySeatEntries.isNotEmpty) {
      final mine = mySeatEntries.first;
      _seatStateStore.setCurrentUser(
        userId: (mine['userId'] ?? '').toString(),
        name: (mine['name'] ?? 'مستخدم').toString(),
        userCode: (mine['userCode'] ?? '').toString(),
        avatarUrl: (mine['avatarUrl'] ?? mine['avatar'] ?? '').toString(),
        countryName: (mine['countryName'] ?? mine['country_name'] ?? '').toString(),
      );
    }
    _seatStateStore.applySnapshot(_seats, mySeat: _mySeat);
    _audienceCount = cached['audienceCount'] is num ? (cached['audienceCount'] as num).toInt() : 0;
    _ownerName = (cached['ownerName'] ?? _ownerName).toString();
    _ownerId = (cached['ownerId'] ?? _ownerId).toString();
    _roomAnnouncement = (cached['announcement'] ?? _roomAnnouncement).toString();
    // Keep the entry loader visible until the authenticated room response arrives.
    // Cached seat data may render underneath, but it does not count as a fresh DB response.
  }

  void _rememberRoomPreview(
    List<Map<String, dynamic>> seats,
    List<Map<String, dynamic>> audienceUsers,
    int audienceCount,
    String ownerName,
    String ownerId,
    String announcement,
  ) {
    _roomPreviewCache[_roomCacheKey] = <String, dynamic>{
      'savedAt': DateTime.now(),
      'seats': seats.map((seat) => Map<String, dynamic>.from(seat)).toList(),
      'audienceUsers': audienceUsers.map((user) => Map<String, dynamic>.from(user)).toList(),
      'audienceCount': audienceCount,
      'ownerName': ownerName,
      'ownerId': ownerId,
      'announcement': announcement,
    };
  }

  void _applySeatData(Map<String, dynamic> data) {
    if (!mounted) return;
    final rawSeats = data['seats'];
    final seats = rawSeats is List
        ? rawSeats.whereType<Map>().map((item) {
            final seat = Map<String, dynamic>.from(item);
            final userId = (seat['userId'] ?? '').toString();
            if ((seat['countryName'] ?? '').toString().trim().isEmpty &&
                (_countryNameCache[userId] ?? '').isNotEmpty) {
              seat['countryName'] = _countryNameCache[userId];
            }
            return seat;
          }).toList()
        : <Map<String, dynamic>>[];
    _rememberCountryNames(seats);
    final nextMySeat = data['mySeat'] is num ? (data['mySeat'] as num).toInt() : null;
    final hasPendingSeatMove = _seatStateStore.hasPendingMoves;
    final effectiveMySeat = hasPendingSeatMove ? _seatStateStore.mySeat : nextMySeat;
    final nextAudienceCount = data['audienceCount'] is num ? (data['audienceCount'] as num).toInt() : _audienceCount;
    final rawAudienceUsers = data['audienceUsers'];
    final nextAudienceUsers = rawAudienceUsers is List
        ? rawAudienceUsers.whereType<Map>().map((item) => Map<String, dynamic>.from(item)).toList()
        : _audienceUsers;
    final owner = data['owner'];
    final nextOwnerName = owner is Map && owner['name'] != null
        ? owner['name'].toString()
        : _ownerName;
    final nextOwnerId = owner is Map
        ? (owner['id'] ?? owner['userId'] ?? owner['uid'] ?? '').toString()
        : _ownerId;
    final nextOwnerAvatarUrl = owner is Map && (owner['avatarUrl'] ?? '').toString().trim().isNotEmpty
        ? owner['avatarUrl'].toString().trim()
        : _ownerAvatarUrl;
    final nextOwnerCountryName = owner is Map && (owner['countryName'] ?? '').toString().trim().isNotEmpty
        ? owner['countryName'].toString().trim()
        : _ownerCountryName;
    final roomData = data['room'];
    final nextRoomLevel = roomData is Map && roomData['level'] is num
        ? (roomData['level'] as num).toInt().clamp(1, 5).toInt()
        : _roomLevel;
    final nextExperienceLevel = roomData is Map && roomData['experienceLevel'] is num
        ? (roomData['experienceLevel'] as num).toInt().clamp(1, 2147483647).toInt()
        : _roomExperienceLevel;
    final nextExperienceExp = roomData is Map && roomData['experienceExp'] is num
        ? (roomData['experienceExp'] as num).toInt().clamp(0, 2147483647).toInt()
        : _roomExperienceExp;
    final nextExperienceTarget = roomData is Map && roomData['experienceNextLevelExp'] is num
        ? (roomData['experienceNextLevelExp'] as num).toInt().clamp(1, 2147483647).toInt()
        : _roomExperienceNextLevelExp;
    final nextDailyExperience = roomData is Map && roomData['dailyExperienceExp'] is num
        ? (roomData['dailyExperienceExp'] as num).toInt().clamp(0, 3000000).toInt()
        : _roomDailyExperienceExp;
    final nextAnnouncement = roomData is Map && roomData['announcement'] != null
        ? roomData['announcement'].toString()
        : _roomAnnouncement;
    final nextDescription = roomData is Map && roomData['description'] != null
        ? roomData['description'].toString()
        : _roomDescription;
    final nextGiftPrice = roomData is Map && roomData['giftPrice'] != null
        ? roomData['giftPrice'].toString()
        : _roomGiftPrice;
    final nextMicCount = roomData is Map && roomData['micCount'] is num
        ? (roomData['micCount'] as num).toInt().clamp(2, 24).toInt()
        : _micCount;
    final nextMicLayoutId = roomData is Map && roomData['micLayoutId'] != null
        ? roomData['micLayoutId'].toString().trim()
        : _micLayoutId;
    final nextIsOwner = data['isOwner'] == true;
    final nextIsModerator = data['isModerator'] == true;
    final meData = data['me'];
    if (meData is Map) {
      _seatStateStore.setCurrentUser(
        userId: (meData['id'] ?? '').toString(),
        name: (meData['name'] ?? 'مستخدم').toString(),
        userCode: (meData['userCode'] ?? '').toString(),
        avatarUrl: (meData['avatarUrl'] ?? '').toString(),
        countryName: (meData['countryName'] ?? meData['country_name'] ?? '').toString(),
      );
    }
    if (!_seatStateStore.hasPendingMoves) {
      _seatStateStore.applySnapshot(seats, mySeat: nextMySeat);
    }
    final nextSelfMuted = meData is Map && meData['isMuted'] == true;
    final nextIsBanned = meData is Map && meData['isBanned'] == true;
    final nextVoiceEnabled = data['voiceEnabled'] != false;
    _rememberRoomPreview(seats, nextAudienceUsers, nextAudienceCount, nextOwnerName, nextOwnerId, nextAnnouncement);
    final voiceJustDisabled = _voiceEnabled && !nextVoiceEnabled;
    final voiceJustEnabled = !_voiceEnabled && nextVoiceEnabled;
    final lostMySeat = _mySeat != null && effectiveMySeat == null;
    final gainedMySeat = _mySeat == null && effectiveMySeat != null;
    final newlyMuted = !_selfMicMuted && nextSelfMuted;
    final newlyBanned = !_isBannedFromRoom && nextIsBanned;
    final changed = jsonEncode(_seats) != jsonEncode(seats) ||
        _mySeat != effectiveMySeat ||
        _audienceCount != nextAudienceCount ||
        jsonEncode(_audienceUsers) != jsonEncode(nextAudienceUsers) ||
        _ownerName != nextOwnerName ||
        _ownerId != nextOwnerId ||
        _ownerAvatarUrl != nextOwnerAvatarUrl ||
        _ownerCountryName != nextOwnerCountryName ||
        _roomAnnouncement != nextAnnouncement ||
        _roomDescription != nextDescription ||
        _roomGiftPrice != nextGiftPrice ||
        _micCount != nextMicCount ||
        _micLayoutId != nextMicLayoutId ||
        _roomLevel != nextRoomLevel ||
        _roomExperienceLevel != nextExperienceLevel ||
        _roomExperienceExp != nextExperienceExp ||
        _roomExperienceNextLevelExp != nextExperienceTarget ||
        _roomDailyExperienceExp != nextDailyExperience ||
        _amRoomOwner != nextIsOwner ||
        _amRoomModerator != nextIsModerator ||
        _selfMicMuted != nextSelfMuted ||
        _isBannedFromRoom != nextIsBanned ||
        _voiceEnabled != nextVoiceEnabled ||
        _isLoading ||
        _loadError != null;
    if (!mounted) return;
    if (!changed) {
      if (!nextVoiceEnabled) {
        _agoraDesiredPublish = null;
        _agoraJoinedPublish = null;
        unawaited(AgoraRoomBridge.leave());
      }
      return;
    }
    setState(() {
      _seats = seats;
      _mySeat = effectiveMySeat;
      _audienceCount = nextAudienceCount;
      _audienceUsers = nextAudienceUsers;
      _ownerName = nextOwnerName;
      _ownerId = nextOwnerId;
      _ownerAvatarUrl = nextOwnerAvatarUrl;
      _ownerCountryName = nextOwnerCountryName;
      _roomAnnouncement = nextAnnouncement;
      _roomDescription = nextDescription;
      _roomGiftPrice = nextGiftPrice;
      _micCount = nextMicCount;
      _micLayoutId = nextMicLayoutId;
      _roomLevel = nextRoomLevel;
      _roomExperienceLevel = nextExperienceLevel;
      _roomExperienceExp = nextExperienceExp;
      _roomExperienceNextLevelExp = nextExperienceTarget;
      _roomDailyExperienceExp = nextDailyExperience;
      _amRoomOwner = nextIsOwner;
      _amRoomModerator = nextIsModerator;
      _selfMicMuted = nextSelfMuted;
      _isBannedFromRoom = nextIsBanned;
      _voiceEnabled = nextVoiceEnabled;
      _isLoading = false;
      _roomDataReady = true;
      _loadError = null;
    });
    if (!nextVoiceEnabled) {
      for (final timer in _hideTimers.values) {
        timer.cancel();
      }
      _hideTimers.clear();
      speaking.clear();
      _agoraDesiredPublish = null;
      _agoraJoinedPublish = null;
      unawaited(AgoraRoomBridge.leave());
      if (voiceJustDisabled) _showMessage('تم إيقاف الصوت في التطبيق من الإدارة');
      return;
    }
    if (voiceJustEnabled) {
      unawaited(_joinAgora(publish: false));
    } else if (lostMySeat || newlyMuted || newlyBanned) {
      if (newlyMuted) unawaited(AgoraRoomBridge.setMuted(true));
      unawaited(_joinAgora(publish: false));
    } else if ((gainedMySeat || (effectiveMySeat != null && _agoraJoinedPublish == false)) &&
        !nextSelfMuted && !nextIsBanned) {
      unawaited(_joinAgora(publish: true));
    }
  }

  Future<void> _refreshAudioLevels() async {
    if (!mounted || !_voiceEnabled) return;
    try {
      final raw = await AgoraRoomBridge.getVolumeLevels();
      final next = <int, double>{};
      final now = DateTime.now();

      raw.forEach((uid, level) {
        if (level >= 0.0002) {
          next[uid] = level.clamp(0.0, 1.0).toDouble();
          _speakerLastHeardAt[uid] = now;

          // Every detected sound keeps the wave active and restarts its
          // 400ms hide timer, measured from the most recent sound sample.
          final wasSpeaking = speaking.add(uid);
          _hideTimers[uid]?.cancel();
          _hideTimers[uid] = Timer(const Duration(milliseconds: 400), () {
            _hideTimers.remove(uid);
            if (mounted) setState(() => speaking.remove(uid));
          });
          if (wasSpeaking && mounted) {
            setState(() {});
          }
        }
      });

      // Keep the existing speaker-level grace period unchanged for the
      // room's other voice UI; it does not control the circular wave.
      _speakerLastHeardAt.removeWhere(
        (uid, heardAt) =>
            now.difference(heardAt) > const Duration(milliseconds: 7000),
      );
      for (final entry in _speakerLastHeardAt.entries) {
        if (!next.containsKey(entry.key)) {
          next[entry.key] = _speakerLevels[entry.key] ?? 0.003;
        }
      }

      var changed = next.length != _speakerLevels.length;
      if (!changed) {
        for (final entry in next.entries) {
          if (((_speakerLevels[entry.key] ?? 0) - entry.value).abs() > 0.06) {
            changed = true;
            break;
          }
        }
      }
      if (changed && mounted) setState(() => _speakerLevels = next);
    } catch (_) {
      // Meter updates must never interrupt room audio.
    }
  }

  Future<void> _joinAgora({required bool publish}) async {
    if (!_voiceEnabled || _roomId.isEmpty || widget.accessToken.isEmpty) return;
    _agoraDesiredPublish = publish;
    if (_agoraSyncInProgress) return;

    _agoraSyncInProgress = true;
    try {
      while (mounted && _agoraDesiredPublish != null) {
        final targetPublish = _agoraDesiredPublish!;
        _agoraDesiredPublish = null;

        // Join Agora once as broadcaster. Seat changes only renew the token
        // and toggle the microphone track; the channel is never left/rejoined.
        if (_agoraJoinedPublish == null) {
          final response = await http.post(
            Uri.parse('$_apiBase/rooms/${Uri.encodeComponent(_roomId)}/agora-token'),
            headers: _headers,
            body: jsonEncode({'publish': false}),
          ).timeout(const Duration(seconds: 25));
          final data = jsonDecode(response.body);
          if (!mounted) return;
          if (!_voiceEnabled) return;
          if (response.statusCode != 200 || data is! Map || data['ok'] != true) {
            if (mounted) {
              final message = data is Map ? (data['message'] ?? '').toString() : '';
              _showMessage(message.isNotEmpty ? message : 'تعذر الاتصال بخدمة الصوت');
            }
            continue;
          }
          await AgoraRoomBridge.join(
            appId: (data['appId'] ?? '').toString(),
            channel: (data['channel'] ?? '').toString(),
            token: (data['token'] ?? '').toString(),
            uid: (data['uid'] as num).toInt(),
            publish: false,
          );
          if (!mounted) return;
          _agoraJoinedPublish = false;
        }

        if (_agoraDesiredPublish != null && _agoraDesiredPublish != targetPublish) {
          continue;
        }
        if (_agoraJoinedPublish == targetPublish) continue;

        if (targetPublish) {
          final response = await http.post(
            Uri.parse('$_apiBase/rooms/${Uri.encodeComponent(_roomId)}/agora-token'),
            headers: _headers,
            body: jsonEncode({'publish': true}),
          ).timeout(const Duration(seconds: 8));
          final data = jsonDecode(response.body);
          if (!mounted) return;
          if (response.statusCode != 200 || data is! Map || data['ok'] != true || data['canPublish'] != true) {
            if (mounted && _mySeat != null && !_selfMicMuted) _showMessage('تعذر تفعيل المايك، تحقق من صلاحية المقعد');
            continue;
          }
          await AgoraRoomBridge.setPublishing(true, token: (data['token'] ?? '').toString());
        } else {
          final response = await http.post(
            Uri.parse('$_apiBase/rooms/${Uri.encodeComponent(_roomId)}/agora-token'),
            headers: _headers,
            body: jsonEncode({'publish': false}),
          ).timeout(const Duration(seconds: 8));
          final data = jsonDecode(response.body);
          if (response.statusCode == 200 && data is Map && data['ok'] == true) {
            await AgoraRoomBridge.setPublishing(false, token: (data['token'] ?? '').toString());
          } else {
            await AgoraRoomBridge.setPublishing(false);
          }
        }
        if (!mounted) return;
        _agoraJoinedPublish = targetPublish;
      }
    } catch (_) {
      if (_agoraJoinedPublish == null) {
        _agoraJoinedPublish = null;
      } else {
        _agoraJoinedPublish = false;
      }
      if (mounted && _mySeat != null && !_selfMicMuted && !_isBannedFromRoom) {
        _showMessage('تعذر تحديث المايك دون قطع اتصال الغرفة');
      }
    } finally {
      _agoraSyncInProgress = false;
      if (mounted && _agoraDesiredPublish != null) {
        unawaited(_joinAgora(publish: _agoraDesiredPublish!));
      }
    }
  }

  Future<bool> _toggleSelfMic() async {
    final previousMuted = _selfMicMuted;
    final targetMuted = !previousMuted;
    // Mute is applied to the local audio track immediately; server sync follows.
    if (targetMuted) {
      if (mounted) setState(() => _selfMicMuted = true);
      unawaited(AgoraRoomBridge.setMuted(true));
    }
    try {
      final response = await http.post(
        _moderationUri,
        headers: _headers,
        body: jsonEncode({'action': 'self_mic_toggle'}),
      ).timeout(const Duration(seconds: 8));
      final data = jsonDecode(response.body);
      if (response.statusCode == 200 && data is Map && data['ok'] == true) {
        final confirmedMuted = data['isMuted'] == true;
        if (mounted) setState(() => _selfMicMuted = confirmedMuted);
        if (confirmedMuted) {
          unawaited(AgoraRoomBridge.setMuted(true));
          unawaited(_joinAgora(publish: false));
        } else {
          await _joinAgora(publish: true);
        }
        _showMessage(confirmedMuted ? 'تم كتم مايكك' : 'تم فتح مايكك');
        unawaited(_refreshSeats());
        return true;
      }
      if (mounted) setState(() => _selfMicMuted = previousMuted);
      if (targetMuted) unawaited(AgoraRoomBridge.setMuted(false));
      final message = data is Map ? (data['message'] ?? '').toString() : '';
      _showMessage(message.isNotEmpty ? message : 'تعذر تغيير حالة المايك');
    } catch (_) {
      if (mounted) setState(() => _selfMicMuted = previousMuted);
      if (targetMuted) unawaited(AgoraRoomBridge.setMuted(false));
      _showMessage('تعذر الاتصال بالخادم، لم تتغير حالة المايك');
    }
    return false;
  }

  Future<bool> _moderateRoomUser(String targetUserId, String action) async {
    if (!_isRoomOwner && !_amRoomModerator) {
      _showMessage('هذه الصلاحية لمالك الغرفة ومشرفيها فقط');
      return false;
    }
    if (targetUserId.isEmpty) {
      _showMessage('تعذر تحديد المستخدم');
      return false;
    }
    try {
      final response = await http.post(
        _moderationUri,
        headers: _headers,
        body: jsonEncode({'action': action, 'targetUserId': targetUserId}),
      ).timeout(const Duration(seconds: 8));
      final data = jsonDecode(response.body);
      if (response.statusCode == 200 && data is Map && data['ok'] == true) {
        final labels = {
          'toggle_mute': 'تم تحديث كتم المستخدم',
          'kick': 'تم طرد المستخدم من الغرفة',
          'ban': 'تم حظر المستخدم من الغرفة',
          'lower': 'تم إنزال المستخدم من المايك',
        };
        _showMessage(labels[action] ?? 'تم تنفيذ الإجراء');
        await _refreshSeats();
        return true;
      }
      final message = data is Map ? (data['message'] ?? '').toString() : '';
      _showMessage(message.isNotEmpty ? message : response.statusCode == 403
          ? 'ليست لديك صلاحية لتنفيذ هذا الإجراء'
          : 'تعذر تنفيذ الإجراء، حاول مرة أخرى');
    } catch (_) {
      _showMessage('تعذر الاتصال بالخادم، لم يتم تنفيذ الإجراء');
    }
    return false;
  }

  Future<bool> _moderateRoomSeat(int seatNumber, String action) async {
    if (!_isRoomOwner && !_amRoomModerator) {
      _showMessage('هذه الصلاحية لمالك الغرفة ومشرفيها فقط');
      return false;
    }
    if (seatNumber < 1 || seatNumber > _micCount) {
      _showMessage('رقم المايك غير صحيح');
      return false;
    }
    final isLockAction = action == 'toggle_seat_lock';
    // A second tap while the first write is in flight must not invert the
    // requested state again or race a second HTTP write against it.
    if (isLockAction && !_pendingSeatLockRequests.add(seatNumber)) return true;
    final originalSeats = _seats.map((seat) => Map<String, dynamic>.from(seat)).toList();
    final optimisticSeats = originalSeats.map((seat) => Map<String, dynamic>.from(seat)).toList();
    final targetIndex = optimisticSeats.indexWhere((seat) => (seat['seatNumber'] as num?)?.toInt() == seatNumber);
    final currentSeat = targetIndex >= 0 ? optimisticSeats[targetIndex] : <String, dynamic>{};
    final wasLocked = currentSeat['isLocked'] == true || currentSeat['locked'] == true;
    final wasMuted = currentSeat['isMuted'] == true || currentSeat['muted'] == true;
    final optimisticLocked = action == 'toggle_seat_lock' ? !wasLocked : wasLocked;
    final requestAction = action == 'toggle_seat_lock' ? 'set_seat_lock' : action;
    final revision = (_seatModerationRevision[seatNumber] ?? 0) + 1;
    _seatModerationRevision[seatNumber] = revision;
    if (isLockAction) _pendingSeatLockValues[seatNumber] = optimisticLocked;
    final optimisticMuted = action == 'toggle_seat_mute' ? !wasMuted : wasMuted;

    // Update the visible seat state on this frame instead of waiting for HTTP + a second refresh.
    if (targetIndex >= 0) {
      optimisticSeats[targetIndex]['isLocked'] = optimisticLocked;
      optimisticSeats[targetIndex]['locked'] = optimisticLocked;
      optimisticSeats[targetIndex]['isMuted'] = optimisticMuted;
      optimisticSeats[targetIndex]['muted'] = optimisticMuted;
      _applyRealtimeSeatSnapshot(optimisticSeats, mySeat: _mySeat);
    }

    try {
      final response = await http.post(
        _moderationUri,
        headers: _headers,
        body: jsonEncode({'action': requestAction, 'seatNumber': seatNumber, if (requestAction == 'set_seat_lock') 'isLocked': optimisticLocked}),
      ).timeout(const Duration(seconds: 8));
      final data = jsonDecode(response.body);
      if (response.statusCode == 200 && data is Map && data['ok'] == true) {
        if (_seatModerationRevision[seatNumber] != revision) return true;
        final confirmedLocked = data['isLocked'] == true;
        final confirmedMuted = data['isMuted'] == true;
        if (isLockAction) _pendingSeatLockValues[seatNumber] = confirmedLocked;
        final confirmedSeats = _seats.map((seat) => Map<String, dynamic>.from(seat)).toList();
        final confirmedIndex = confirmedSeats.indexWhere((seat) => (seat['seatNumber'] as num?)?.toInt() == seatNumber);
        if (confirmedIndex >= 0) {
          confirmedSeats[confirmedIndex]['isLocked'] = confirmedLocked;
          confirmedSeats[confirmedIndex]['locked'] = confirmedLocked;
          confirmedSeats[confirmedIndex]['isMuted'] = confirmedMuted;
          confirmedSeats[confirmedIndex]['muted'] = confirmedMuted;
          _applyRealtimeSeatSnapshot(confirmedSeats, mySeat: _mySeat);
        }
        _showMessage(action == 'toggle_seat_lock'
            ? (confirmedLocked ? 'تم قفل المايك' : 'تم فتح المايك')
            : (confirmedMuted ? 'تم كتم المايك' : 'تم فتح كتم المايك'));
        return true;
      }
      if (_seatModerationRevision[seatNumber] == revision) {
        if (isLockAction) _pendingSeatLockValues.remove(seatNumber);
        _applyRealtimeSeatSnapshot(originalSeats, mySeat: _mySeat);
        unawaited(_refreshSeats());
      }
      final message = data is Map ? (data['message'] ?? '').toString() : '';
      _showMessage(message.isNotEmpty ? message : response.statusCode == 403
          ? 'ليست لديك صلاحية للتحكم بهذا المايك'
          : 'تعذر تحديث المايك، حاول مرة أخرى');
    } catch (_) {
      // Ignore stale failures from an older tap; a newer microphone action
      // may already have updated the visible state.
      if (_seatModerationRevision[seatNumber] == revision) {
        if (isLockAction) _pendingSeatLockValues.remove(seatNumber);
        _applyRealtimeSeatSnapshot(originalSeats, mySeat: _mySeat);
        unawaited(_refreshSeats());
        _showMessage('تعذر الاتصال بالخادم، لم تتغير حالة المايك');
      }
    } finally {
      if (isLockAction) {
        _pendingSeatLockRequests.remove(seatNumber);
        _pendingSeatLockValues.remove(seatNumber);
      }
    }
    return false;
  }

  Future<void> _sendHeartbeat() async {
    if (DateTime.now().difference(_lastHeartbeat) < const Duration(seconds: 15)) return;
    _lastHeartbeat = DateTime.now();
    try {
      await http.post(_seatsUri, headers: _headers, body: jsonEncode({'heartbeat': true}))
          .timeout(const Duration(seconds: 5));
    } catch (_) {}
  }

  bool get _isRoomOwner => _amRoomOwner;

  void _scrollChatToBottom({bool animated = true}) {
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted || !_roomMessagesController.hasClients) return;
      final target = _roomMessagesController.position.maxScrollExtent;
      if (animated) {
        _roomMessagesController.animateTo(target, duration: const Duration(milliseconds: 300), curve: Curves.easeOutQuart);
      } else {
        _roomMessagesController.jumpTo(target);
      }
    });
  }

  void _appendLocalMessage(Message message) => _mergeRoomMessages([message]);

  void _mergeRoomMessages(Iterable<Message> incoming) {
    if (!mounted) return;

    // Keep the reader's position when they are browsing older chat messages.
    // Only follow new messages automatically when the list was already near its bottom.
    final shouldFollowLatest = _messages.isNotEmpty &&
        (!_roomMessagesController.hasClients ||
            (_roomMessagesController.position.maxScrollExtent -
                    _roomMessagesController.position.pixels) <=
                96);

    final ordered = incoming.toList()..sort((a, b) => a.createdAt.compareTo(b.createdAt));
    var insertedAny = false;
    for (final message in ordered) {
      if (message.id.isEmpty || !_messageIds.add(message.id)) continue;
      _messages.add(message);
      insertedAny = true;
      final listState = _roomAnimatedListKey.currentState;
      if (listState != null) {
        listState.insertItem(_messages.length, duration: const Duration(milliseconds: 400));
      } else {
        setState(() {});
      }
    }
    if (insertedAny && shouldFollowLatest) {
      _scrollChatToBottom();
    }
  }

  Message _messageFromApi(Map<String, dynamic> item, {String type = 'text'}) {
    final messageText = (item['message'] ?? item['text'] ?? '').toString();
    final messageId = (item['id'] ?? '').toString();
    if (messageId.isNotEmpty) {
      _messageIdentities[messageId] = _RoomMessageIdentity.fromJson(item);
    }
    final resolvedType = type == 'text' && messageText == 'انضم للغرفة'
        ? 'system'
        : type;
    return Message(
      id: (item['id'] ?? '').toString(),
      type: resolvedType,
      senderId: (item['userId'] ?? item['senderId'] ?? item['user_id'] ?? item['sender_id'] ?? '').toString(),
      senderName: (item['name'] ?? item['senderName'] ?? item['displayName'] ?? 'مستخدم').toString(),
      senderAvatar: (item['senderAvatar'] ?? item['senderAvatarUrl'] ?? item['avatarUrl'] ?? item['avatar'] ?? item['photoUrl'] ?? item['photo_url'] ?? '').toString(),
      text: messageText,
      imageUrl: (item['imageUrl'] ?? item['image_url'] ?? '').toString().trim().isEmpty
          ? null
          : (item['imageUrl'] ?? item['image_url']).toString().trim(),
      kind: item['kind']?.toString(),
      value: item['value']?.toString(),
      createdAt: DateTime.tryParse((item['createdAt'] ?? '').toString()) ?? DateTime.now(),
    );
  }

  void _handleRoomChatEvent(dynamic rawEvent) {
    try {
      final decoded = jsonDecode(rawEvent.toString());
      if (decoded is! Map) return;
      final eventType = (decoded['type'] ?? 'message').toString();
      if (eventType == 'clear_chat') {
        _clearRoomChatLocally();
        return;
      }
      final rawMessage = decoded['message'];
      if (rawMessage is! Map) return;
      final item = Map<String, dynamic>.from(rawMessage);
      final type = eventType == 'system'
          ? 'system'
          : eventType == 'announcement'
              ? 'announcement'
              : 'text';
      _appendLocalMessage(_messageFromApi(item, type: type));

    } catch (_) {
      // Ignore malformed or unrelated stream frames without interrupting the chat.
    }
  }

  Future<String?> _askRoomEntryPassword() async {
    final controller = TextEditingController();
    var invalid = false;
    try {
      return await showDialog<String>(
        context: context,
        barrierDismissible: false,
        builder: (dialogContext) => Directionality(
          textDirection: TextDirection.rtl,
          child: StatefulBuilder(
            builder: (context, setDialogState) => Dialog(
              backgroundColor: Colors.white,
              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(22)),
              child: Padding(
                padding: const EdgeInsets.all(22),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Text('الغرفة مقفلة', style: TextStyle(fontSize: 18, fontWeight: FontWeight.w700, color: HL.c(0xFF222222))),
                    const SizedBox(height: 8),
                    const Text('أدخل كلمة المرور المكوّنة من 6 أرقام للدخول', textAlign: TextAlign.center, style: TextStyle(color: Color(0xFF777777))),
                    const SizedBox(height: 18),
                    TextField(
                      controller: controller,
                      autofocus: true,
                      obscureText: true,
                      keyboardType: TextInputType.number,
                      textAlign: TextAlign.center,
                      maxLength: 6,
                      inputFormatters: [FilteringTextInputFormatter.digitsOnly],
                      style: TextStyle(fontSize: 22, letterSpacing: 12, color: HL.c(0xFF222222)),
                      decoration: InputDecoration(
                        counterText: '',
                        hintText: '••••••',
                        errorText: invalid ? 'كلمة المرور غير صحيحة' : null,
                        filled: true,
                        fillColor: const Color(0xFFF7F7F7),
                        border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                      ),
                      onChanged: (_) => setDialogState(() => invalid = false),
                    ),
                    const SizedBox(height: 16),
                    Row(
                      children: [
                        Expanded(child: TextButton(
                          onPressed: () => Navigator.of(dialogContext).pop(),
                          child: const Text('إلغاء', style: TextStyle(color: Color(0xFF999999))),
                        )),
                        Expanded(child: ElevatedButton(
                          onPressed: () {
                            if (!RegExp(r'^[0-9]{6}$').hasMatch(controller.text)) {
                              setDialogState(() => invalid = true);
                              return;
                            }
                            Navigator.of(dialogContext).pop(controller.text);
                          },
                          style: ElevatedButton.styleFrom(
                            backgroundColor: _gold,
                            foregroundColor: Colors.white,
                            shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(11)),
                          ),
                          child: const Text('دخول'),
                        )),
                      ],
                    ),
                  ],
                ),
              ),
            ),
          ),
        ),
      );
    } finally {
      controller.dispose();
    }
  }

  Future<void> _startRoomChat() async {
    if (_chatStarting || _chatSessionActive || _roomId.isEmpty || widget.accessToken.isEmpty) return;
    _chatStarting = true;
    try {
      http.Response response;
      dynamic data;
      response = await http.post(
        _chatSessionUri,
        headers: _headers,
        body: jsonEncode({'action': 'join'}),
      ).timeout(const Duration(seconds: 10));
      data = jsonDecode(response.body);

      if (response.statusCode == 423 &&
          data is Map &&
          data['error'] == 'room_password_required' &&
          mounted) {
        var joined = false;
        for (var attempt = 0; attempt < 3; attempt++) {
          final password = await _askRoomEntryPassword();
          if (password == null || !mounted) {
            if (mounted) Navigator.of(context).maybePop();
            return;
          }
          response = await http.post(
            _chatSessionUri,
            headers: _headers,
            body: jsonEncode({'action': 'join', 'password': password}),
          ).timeout(const Duration(seconds: 10));
          data = jsonDecode(response.body);
          if (response.statusCode == 200 && data is Map && data['ok'] == true) {
            joined = true;
            break;
          }
          if (data is Map && data['error'] == 'room_password_incorrect') {
            _showMessage('كلمة المرور غير صحيحة، حاول مرة أخرى');
            continue;
          }
          break;
        }
        if (!joined) {
          if (mounted && (response.statusCode != 423)) {
            final error = data is Map ? (data['message'] ?? data['error'] ?? '').toString() : '';
            _showMessage(error.isNotEmpty ? error : 'تعذر الدخول إلى الغرفة');
          }
          return;
        }
      }

      if (response.statusCode != 200 || data is! Map || data['ok'] != true) {
        if (mounted) {
          final error = data is Map ? (data['message'] ?? data['error'] ?? '').toString() : '';
          _showMessage(error.isNotEmpty ? error : 'تعذر الاتصال بدردشة الغرفة');
        }
        return;
      }
      if (!mounted) {
        http.post(_chatSessionUri, headers: _headers, body: jsonEncode({'action': 'leave'}))
            .timeout(const Duration(seconds: 4)).catchError((_) => http.Response('', 500));
        return;
      }
      _chatSessionActive = true;
      // Fetch chat history and establish the live stream concurrently.
      // A slow WebSocket handshake must not delay the first visible messages.
      unawaited(_refreshSeats());
      unawaited(_loadRoomMessages());
      unawaited(_connectRoomChatSocket());
      _startChatFallbackPolling();
    } catch (_) {
      if (mounted) _showMessage('تعذر الاتصال بدردشة الغرفة، جارٍ إعادة المحاولة');
      if (_chatSessionActive) {
        _scheduleChatReconnect();
        _startChatFallbackPolling();
      }
    } finally {
      _chatStarting = false;
    }
  }

  Future<void> _connectRoomChatSocket() async {
    if (!_chatSessionActive || _chatConnecting || !mounted) return;
    _chatConnecting = true;
    WebSocketChannel? channel;
    try {
      final connectedChannel = WebSocketChannel.connect(
        _chatStreamUri,
        protocols: ['happy-live-chat', widget.accessToken],
      );
      channel = connectedChannel;
      _chatChannel = connectedChannel;
      _chatSubscription = connectedChannel.stream.listen(
        _handleRoomChatEvent,
        onError: (_) => _handleChatSocketClosed(connectedChannel),
        onDone: () => _handleChatSocketClosed(connectedChannel),
        cancelOnError: true,
      );
      await connectedChannel.ready.timeout(const Duration(seconds: 8));
      if (!mounted || !identical(_chatChannel, connectedChannel)) return;
      _chatSocketConnected = true;
      _chatReconnectAttempts = 0;
      _chatReconnectTimer?.cancel();
      _chatReconnectTimer = null;
      _chatFallbackTimer?.cancel();
      _chatFallbackTimer = null;
      // Reconcile history after every initial connection or reconnect so messages
      // sent while this client was offline are not missed.
      unawaited(_loadRoomMessages());
    } catch (_) {
      if (channel != null && identical(_chatChannel, channel)) {
        _chatChannel = null;
        _chatSocketConnected = false;
        _chatSubscription?.cancel();
        _chatSubscription = null;
        channel.sink.close();
      }
      if (_chatSessionActive && mounted) {
        _scheduleChatReconnect();
        _startChatFallbackPolling();
      }
    } finally {
      _chatConnecting = false;
    }
  }

  void _handleChatSocketClosed(WebSocketChannel channel) {
    if (!identical(_chatChannel, channel)) return;
    _chatChannel = null;
    _chatSocketConnected = false;
    _chatSubscription?.cancel();
    _chatSubscription = null;
    if (_chatSessionActive && mounted) {
      _scheduleChatReconnect();
      _startChatFallbackPolling();
    }
  }

  void _scheduleChatReconnect() {
    if (!_chatSessionActive || !mounted || (_chatReconnectTimer?.isActive ?? false)) return;
    const delays = [1, 2, 4, 8, 16, 30];
    final index = _chatReconnectAttempts < delays.length ? _chatReconnectAttempts : delays.length - 1;
    final delay = delays[index];
    _chatReconnectAttempts++;
    _chatReconnectTimer = Timer(Duration(seconds: delay), () {
      _chatReconnectTimer = null;
      _connectRoomChatSocket();
    });
  }

  void _startChatFallbackPolling() {
    if (!_chatSessionActive || (_chatFallbackTimer?.isActive ?? false)) return;
    _chatFallbackTimer = Timer.periodic(const Duration(seconds: 4), (_) {
      if (_chatSessionActive && !_chatSocketConnected) _loadRoomMessages();
    });
  }

  Future<void> _loadRoomMessages() async {
    if (!_chatSessionActive || _chatHistoryLoading) return;
    _chatHistoryLoading = true;
    try {
      final response = await http.get(_messagesUri, headers: _headers)
          .timeout(const Duration(seconds: 8));
      final data = jsonDecode(response.body);
      if (response.statusCode != 200 || data is! Map || data['ok'] != true) return;
      final rawMessages = data['messages'];
      if (rawMessages is! List) return;
      final messages = rawMessages
          .whereType<Map>()
          .map((item) => _messageFromApi(Map<String, dynamic>.from(item)))
          .where((message) => message.id.isNotEmpty)
          .toList();
      _mergeRoomMessages(messages);
    } catch (_) {
      // Keep the current conversation visible; the next fallback poll retries.
    } finally {
      _chatHistoryLoading = false;
    }
  }

  Future<void> _pickAndSendRoomImage() async {
    if (_chatImageUploading || _chatSending) return;
    if (DateTime.now().difference(_lastLocalMessageAt).inMilliseconds < 1000) {
      _showMessage('انتظر ثانية قبل إرسال صورة أخرى');
      return;
    }
    try {
      final picked = await ImagePicker().pickImage(
        source: ImageSource.gallery,
        imageQuality: 84,
        maxWidth: 1920,
        maxHeight: 1920,
      );
      if (picked == null) return;
      final bytes = await picked.readAsBytes();
      if (bytes.isEmpty) throw Exception('تعذر قراءة الصورة المحددة');
      if (bytes.length > 10 * 1024 * 1024) throw Exception('حجم الصورة يتجاوز 10 ميجابايت');
      if (!mounted) return;
      setState(() => _chatImageUploading = true);
      final authResponse = await http.get(
        Uri.parse('$_apiBase/imagekit/auth'),
        headers: _headers,
      ).timeout(const Duration(seconds: 10));
      final authData = jsonDecode(authResponse.body);
      if (authResponse.statusCode != 200 || authData is! Map ||
          authData['token'] == null || authData['signature'] == null ||
          authData['expire'] == null || authData['publicKey'] == null) {
        throw Exception('تعذر تجهيز رفع الصورة');
      }
      final uploadRequest = http.MultipartRequest(
        'POST',
        Uri.parse('https://upload.imagekit.io/api/v1/files/upload'),
      );
      uploadRequest.fields.addAll({
        'fileName': picked.name,
        'folder': '/happy-live/room-chat',
        'useUniqueFileName': 'true',
        'publicKey': authData['publicKey'].toString(),
        'token': authData['token'].toString(),
        'expire': authData['expire'].toString(),
        'signature': authData['signature'].toString(),
      });
      uploadRequest.files.add(http.MultipartFile.fromBytes(
        'file',
        bytes,
        filename: picked.name,
      ));
      final uploadStream = await uploadRequest.send().timeout(const Duration(seconds: 60));
      final uploadResponse = await http.Response.fromStream(uploadStream);
      final uploadData = jsonDecode(uploadResponse.body);
      final imageUrl = uploadData is Map ? (uploadData['url'] ?? '').toString() : '';
      if (uploadResponse.statusCode != 200 || !imageUrl.startsWith('https://')) {
        final reason = uploadData is Map
            ? (uploadData['message'] ?? uploadData['help'] ?? uploadData['error'] ?? '').toString()
            : '';
        throw Exception(reason.isEmpty ? 'فشل رفع الصورة' : reason);
      }
      if (!mounted) return;
      await _sendRoomMessage(imageUrl: imageUrl);
    } catch (error) {
      if (mounted) _showMessage(error.toString().replaceFirst('Exception: ', ''));
    } finally {
      if (mounted) setState(() => _chatImageUploading = false);
    }
  }

  Future<void> _sendRoomMessage({String? imageUrl}) async {
    final text = _messageController.text.trim();
    final hasImage = imageUrl != null && imageUrl.startsWith('https://');
    if ((text.isEmpty && !hasImage) || _chatSending) return;
    if (text.length > 100) {
      _showMessage('الرسالة يجب ألا تتجاوز 100 حرف');
      return;
    }
    // Word Filter 1.1.10: فحص محلي بنفس قائمة السيرفر قبل الإرسال.
    final refusal = await WordFilter.refusal(text, 'message');
    if (refusal != null) {
      _showMessage(refusal);
      return;
    }

    // Wait for the room chat session instead of silently dropping the first tap
    // while the room is still connecting.
    if (!_chatSessionActive) {
      if (_chatStarting) {
        final waitUntil = DateTime.now().add(const Duration(seconds: 12));
        while (_chatStarting && !_chatSessionActive && DateTime.now().isBefore(waitUntil)) {
          await Future<void>.delayed(const Duration(milliseconds: 100));
        }
      } else {
        await _startRoomChat();
      }
      if (!_chatSessionActive) {
        if (mounted) _showMessage('تعذر الاتصال بالدردشة، حاول الإرسال مرة أخرى');
        return;
      }
    }

    final now = DateTime.now();
    if (now.difference(_lastLocalMessageAt).inMilliseconds < 1000) {
      _showMessage('انتظر ثانية قبل إرسال رسالة أخرى');
      return;
    }

    _chatSending = true;
    try {
      final response = await http.post(
        _messagesUri,
        headers: _headers,
        body: jsonEncode({'message': text, if (hasImage) 'imageUrl': imageUrl}),
      ).timeout(const Duration(seconds: 12));
      final dynamic data = jsonDecode(response.body);
      if (response.statusCode == 200 && data is Map && data['ok'] == true) {
        _lastLocalMessageAt = DateTime.now();
        final rawMessages = data['messages'];
        if (rawMessages is List && rawMessages.isNotEmpty) {
          _mergeRoomMessages(rawMessages
              .whereType<Map>()
              .map((item) => _messageFromApi(Map<String, dynamic>.from(item))));
        } else if (mounted) {
          _showMessage('تم الإرسال، لكن تعذر عرض الرسالة محلياً');
        }
        if (text.isNotEmpty && _messageController.text.trim() == text) {
          _messageController.clear();
        }      } else {        final serverMessage = data is Map            ? (data['message'] ?? data['error'] ?? '').toString()
            : '';
        if (mounted) {
          _showMessage(serverMessage.isNotEmpty
              ? serverMessage
              : response.statusCode == 401
                  ? 'انتهت جلسة الدخول، سجّل الدخول مجددًا'
                  : response.statusCode == 409
                      ? 'جلسة الدردشة غير نشطة، جارٍ إعادة الاتصال'
                      : 'تعذر إرسال الرسالة، حاول مرة أخرى');
        }
        if (response.statusCode == 409) unawaited(_startRoomChat());
      }
    } catch (error) {
      if (mounted) _showMessage('تعذر إرسال الرسالة، تحقق من الاتصال');
    } finally {
      _chatSending = false;
    }
  }


  Future<void> _playRoomInteraction(RoomInteractionKind kind) async {
    // النتيجة يولّدها الخادم ويبثها في رسالة الغرفة (kind/value).
    if (_chatSending) return;
    if (!_chatSessionActive) {
      await _startRoomChat();
      if (!_chatSessionActive) {
        if (mounted) _showMessage('تعذر الاتصال بالدردشة، حاول مرة أخرى');
        return;
      }
    }
    _chatSending = true;
    try {
      final response = await http.post(
        _messagesUri,
        headers: _headers,
        body: jsonEncode({'message': '', 'kind': kind.wire}),
      ).timeout(const Duration(seconds: 12));
      final dynamic data = jsonDecode(response.body);
      if (response.statusCode == 200 && data is Map && data['ok'] == true) {
        _lastLocalMessageAt = DateTime.now();
        final rawMessages = data['messages'];
        if (rawMessages is List && rawMessages.isNotEmpty) {
          _mergeRoomMessages(rawMessages
              .whereType<Map>()
              .map((item) => _messageFromApi(Map<String, dynamic>.from(item))));
        }
      } else if (mounted) {
        final serverMessage = data is Map
            ? (data['message'] ?? data['error'] ?? '').toString()
            : '';
        _showMessage(serverMessage.isNotEmpty ? serverMessage : 'تعذر إرسال اللعبة، حاول مرة أخرى');
      }
    } catch (_) {
      if (mounted) _showMessage('تعذر إرسال اللعبة، تحقق من الاتصال');
    } finally {
      _chatSending = false;
    }
  }

  Widget _chatAvatar(String avatar, String name, {double size = 34, VoidCallback? onTap}) {
    final avatarWidget = HappyNetworkAvatar(
      url: avatar,
      size: size,
      backgroundColor: const Color(0x40000000),
      fallback: Text(
        name.isEmpty ? '؟' : name.characters.first,
        style: const TextStyle(color: Colors.white, fontSize: 12, fontWeight: FontWeight.w800),
      ),
    );
    if (onTap == null) return avatarWidget;
    return SizedBox(
      width: size,
      height: size,
      child: Material(
        color: Colors.transparent,
        shape: const CircleBorder(),
        clipBehavior: Clip.antiAlias,
        child: InkWell(customBorder: const CircleBorder(), onTap: onTap, child: avatarWidget),
      ),
    );
  }

  void _showChatUserProfile(Message message) {
    if (!mounted || message.senderId.trim().isEmpty) return;
    final matchingSeat = _seats.where((seat) =>
      (seat['userId'] ?? '').toString() == message.senderId).toList();
    final cachedUser = <String, dynamic>{
      if (matchingSeat.isNotEmpty) ...matchingSeat.first,
      'userId': message.senderId,
      'name': message.senderName,
      'displayName': message.senderName,
      'avatarUrl': message.senderAvatar,
      'avatar': message.senderAvatar,
      'isMe': matchingSeat.any((seat) => seat['isMe'] == true),
    };

    // Resolve the permanent profile by account UUID, not by the active audience
    // list. A user can leave the room and their old message remains tappable.
    final profileFuture = http.get(
      Uri.parse('$_apiBase/users/${Uri.encodeComponent(message.senderId)}/profile'),
      headers: _headers,
    ).timeout(const Duration(seconds: 12));

    showModalBottomSheet<void>(
      context: context,
      backgroundColor: Colors.transparent,
      barrierColor: Colors.black.withOpacity(.55),
      isScrollControlled: true,
      useRootNavigator: true,
      enableDrag: true,
      builder: (sheetContext) => FutureBuilder<http.Response>(
        future: profileFuture,
        builder: (context, snapshot) {
          if (snapshot.connectionState != ConnectionState.done) {
            return SafeArea(
              top: false,
              child: Padding(
                padding: EdgeInsets.all(32),
                child: Center(child: CircularProgressIndicator(color: _gold)),
              ),
            );
          }
          var user = Map<String, dynamic>.from(cachedUser);
          final response = snapshot.data;
          if (response != null && response.statusCode == 200) {
            try {
              final decoded = jsonDecode(response.body);
              if (decoded is Map && decoded['ok'] == true && decoded['profile'] is Map) {
                final profile = Map<String, dynamic>.from(decoded['profile'] as Map);
                user.addAll(profile);
                user['userId'] = profile['userId'] ?? message.senderId;
                user['name'] = profile['name'] ?? message.senderName;
                user['displayName'] = user['name'];
                user['userCode'] = profile['userCode'] ?? '';
                user['avatarUrl'] = profile['avatarUrl'] ?? message.senderAvatar;
                user['countryName'] = profile['country'] ?? '';
                user['country_name'] = profile['country'] ?? '';
                user['isMe'] = profile['isMine'] == true;
              }
            } catch (_) {
              // Keep the message snapshot as a safe fallback if the response is malformed.
            }
          }
          final isMe = user['isMe'] == true;
          return UserInfoBottomSheet(
            user: user,
            isMe: isMe,
            canModerate: !isMe && (_isRoomOwner || _amRoomModerator) &&
                user['isRoomOwner'] != true && user['isRoomModerator'] != true,
            selfMicMuted: isMe ? _selfMicMuted : user['isMuted'] == true,
            onToggleSelfMic: _toggleSelfMic,
            onModerateUser: _moderateRoomUser,
            accessToken: widget.accessToken,
            onSendGift: (target) => _openRoomGiftPicker(targetRecipient: target),
          );
        },
      ),
    );
  }

  void _showRoomChatImage(String imageUrl) {
    showDialog<void>(
      context: context,
      barrierColor: Colors.black.withOpacity(.92),
      builder: (dialogContext) => Dialog(
        backgroundColor: Colors.transparent,
        insetPadding: const EdgeInsets.all(12),
        child: Stack(
          children: [
            Center(
              child: InteractiveViewer(
                minScale: .8,
                maxScale: 4,
                child: Image.network(imageUrl, fit: BoxFit.contain),
              ),
            ),
            Positioned(
              top: 0,
              left: 0,
              child: IconButton(
                onPressed: () => Navigator.of(dialogContext).pop(),
                icon: const Icon(Icons.close_rounded, color: Colors.white, size: 28),
              ),
            ),
          ],
        ),
      ),
    );
  }

  /// One comment line of the room, as TGParty draws it
  /// (`messages_view.dart`): face 30, name 13, the mini identity
  /// row under the name when the message carries level badges, and
  /// the grey 25% bubble (radius 3, padding 5, text 12, mentions
  /// in the pinned gold). System and entrance lines are the grey
  /// 25% box of radius 4. Theme looks recolour the same line
  /// through [HL.roomStage]; the classic look is the pack's own.
  Widget _roomMessageItem(Message message) {
    final isSystem = message.type == 'system' ||
        message.type == 'join' ||
        message.type == 'announcement' ||
        message.text == 'انضم للغرفة' ||
        message.text == 'غادر الغرفة';
    if (isSystem) return _roomSystemLine(message);

    final stage = HL.roomStage;
    final identity = _messageIdentities[message.id];
    final hasIdentity = identity != null &&
        (identity.charmBadgeUrl.isNotEmpty ||
            identity.wealthBadgeUrl.isNotEmpty ||
            identity.charmLevel > 0 ||
            identity.wealthLevel > 0);
    final interaction = RoomInteractionKindWire.fromWire(message.kind);
    final hasImage =
        message.imageUrl != null && message.imageUrl!.startsWith('https://');

    final bubbleContent = Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        if (message.text.trim().isNotEmpty && interaction == null)
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 8),
            child: Text.rich(
              _mentionSpans(message.text),
              style: const TextStyle(color: Colors.white, fontSize: 12),
            ),
          ),
        if (interaction != null)
          RoomInteractionResult(
            key: ValueKey('room-interaction-${message.id}'),
            kind: interaction,
            value: message.value ?? message.text,
          ),
        if (hasImage) ...[
          if (message.text.trim().isNotEmpty) const SizedBox(height: 5),
          GestureDetector(
            onTap: () => _showRoomChatImage(message.imageUrl!),
            child: ClipRRect(
              borderRadius: BorderRadius.circular(3),
              child: Image.network(
                message.imageUrl!,
                width: 220,
                height: 170,
                fit: BoxFit.cover,
                errorBuilder: (_, __, ___) => const SizedBox(
                  width: 220,
                  height: 90,
                  child: Center(
                      child: Icon(Icons.broken_image_outlined,
                          color: Colors.white70)),
                ),
              ),
            ),
          ),
        ],
      ],
    );

    // A worn bubble picture is drawn behind the text instead of
    // the grey box (`bu` in the pack); the grey stays under it so
    // a failed picture still leaves a readable line.
    final bubbleUrl = identity?.bubbleUrl ?? '';
    final bubble = Container(
      padding: const EdgeInsets.all(5),
      decoration: BoxDecoration(
        color: stage.commentsLook == 'zujaji'
            ? Colors.transparent
            : stage.commentFill ?? _lineGrey,
        borderRadius: BorderRadius.circular(
            stage.commentsLook == 'classic' ? 3 : stage.commentRadius),
        border: stage.commentBorder == null
            ? null
            : Border.all(color: stage.commentBorder!, width: 1),
        image: bubbleUrl.startsWith('http')
            ? DecorationImage(
                image: NetworkImage(bubbleUrl),
                fit: BoxFit.fill,
              )
            : null,
      ),
      child: bubbleContent,
    );

    final line = Padding(
      padding: const EdgeInsets.all(5),
      child: Row(
        textDirection: TextDirection.rtl,
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          GestureDetector(
            onLongPress: () => _mentionSender(message),
            child: _chatAvatar(
              message.senderAvatar,
              message.senderName,
              size: 30,
              onTap: () => _showChatUserProfile(message),
            ),
          ),
          const SizedBox(width: 8),
          Expanded(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                GestureDetector(
                  behavior: HitTestBehavior.opaque,
                  onTap: () => _showChatUserProfile(message),
                  child: SizedBox(
                    width: 110,
                    child: Text(
                      message.senderName,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: TextStyle(
                        color: stage.nameInk ?? Colors.white,
                        fontSize: 13,
                        fontWeight: FontWeight.w500,
                      ),
                    ),
                  ),
                ),
                if (hasIdentity) ...[
                  const SizedBox(height: 4),
                  _messageIdentityRow(identity),
                ],
                const SizedBox(height: 4),
                Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: stage.commentsLook == 'zujaji'
                      ? RoomGlassSurface(
                          fill: stage.commentFill!,
                          border: stage.commentBorder!,
                          radius: stage.commentRadius,
                          blur: stage.glassBlur,
                          child: bubble,
                        )
                      : bubble,
                ),
              ],
            ),
          ),
        ],
      ),
    );
    return _roomInkHalo(line);
  }

  /// The mini identity row of a comment: the charm plate, then the
  /// wealth plate, each in its own shape; a level without a plate
  /// picture is written as its number, a level of 0 draws nothing.
  Widget _messageIdentityRow(_RoomMessageIdentity identity) {
    Widget? plate(String badgeUrl, int level) {
      if (badgeUrl.isNotEmpty) {
        return Image.network(
          badgeUrl,
          height: 16,
          fit: BoxFit.contain,
          errorBuilder: (_, __, ___) => const SizedBox.shrink(),
        );
      }
      if (level <= 0) return null;
      return Container(
        padding: const EdgeInsets.symmetric(horizontal: 5, vertical: 1),
        decoration: BoxDecoration(
          color: Colors.black.withValues(alpha: 0.25),
          borderRadius: BorderRadius.circular(8),
        ),
        child: Text(
          'Lv.$level',
          style: const TextStyle(
            color: Colors.white,
            fontSize: 10,
            fontWeight: FontWeight.w700,
            height: 1.1,
          ),
        ),
      );
    }

    final plates = <Widget?>[
      plate(identity.charmBadgeUrl, identity.charmLevel),
      plate(identity.wealthBadgeUrl, identity.wealthLevel),
    ].whereType<Widget>().toList();
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        for (var i = 0; i < plates.length; i++) ...[
          if (i > 0) const SizedBox(width: 4),
          plates[i],
        ],
      ],
    );
  }

  /// Long-pressing a face writes a mention of its owner into the
  /// composer, as the pack opens its input board with `@name`.
  void _mentionSender(Message message) {
    final name = message.senderName.trim().replaceAll(' ', '_');
    if (name.isEmpty) return;
    final current = _messageController.text;
    _messageController.text =
        current.isEmpty ? '@$name ' : '$current @$name ';
    _messageController.selection = TextSelection.collapsed(
        offset: _messageController.text.length);
    _roomChatFocusNode.requestFocus();
  }

  static final RegExp _mentionRegex = RegExp(r'@\w+');

  /// Message text with `@mentions` in the pinned gold.
  TextSpan _mentionSpans(String text) {
    final spans = <TextSpan>[];
    text.splitMapJoin(
      _mentionRegex,
      onMatch: (match) {
        spans.add(TextSpan(
          text: match[0],
          style: const TextStyle(color: _gold, fontSize: 12),
        ));
        return '';
      },
      onNonMatch: (nonMatch) {
        spans.add(TextSpan(text: nonMatch));
        return '';
      },
    );
    return TextSpan(children: spans);
  }

  /// A system / entrance line: the grey 25% box, radius 4, padding
  /// 5. An entrance reads «<الاسم> دخل الغرفة» with the name in
  /// the pinned gold and the rest white; other system text is
  /// written in the gold itself.
  Widget _roomSystemLine(Message message) {
    final stage = HL.roomStage;
    final systemInk = stage.systemInk ?? _gold;
    final entered = message.text == 'انضم للغرفة' ||
        message.text.contains('دخل الغرفة');
    final left = message.text == 'غادر الغرفة' ||
        message.text.contains('غادر الغرفة');
    final Widget text;
    if ((entered || left) && message.senderName.trim().isNotEmpty) {
      text = Text.rich(
        TextSpan(children: [
          TextSpan(
            text: message.senderName.trim(),
            style: const TextStyle(color: Colors.white, fontSize: 12),
          ),
          TextSpan(
            text: entered ? ' دخل الغرفة' : ' غادر الغرفة',
            style: const TextStyle(color: Colors.white, fontSize: 12),
          ),
        ]),
      );
    } else {
      text = Text(
        message.text,
        style: TextStyle(color: systemInk, fontSize: 12),
      );
    }
    final box = Container(
      width: double.infinity,
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 5),
      decoration: BoxDecoration(
        color: stage.commentsLook == 'zujaji'
            ? Colors.transparent
            : Colors.white.withValues(alpha: 0.14),
        borderRadius: BorderRadius.circular(
            stage.commentsLook == 'classic' ? 4 : stage.commentRadius),
        border: stage.commentBorder == null
            ? null
            : Border.all(color: stage.commentBorder!, width: 1),
      ),
      child: text,
    );
    return _roomInkHalo(Padding(
      padding: const EdgeInsets.all(5),
      child: Align(
        alignment: AlignmentDirectional.centerStart,
        child: stage.commentsLook == 'zujaji'
            ? RoomGlassSurface(
                fill: stage.commentFill!,
                border: stage.commentBorder!,
                radius: stage.commentRadius,
                blur: stage.glassBlur,
                child: box,
              )
            : box,
      ),
    ));
  }

  /// The dark halo the mico look puts on comment ink.
  Widget _roomInkHalo(Widget child) {
    if (!HL.roomStage.inkHalo) return child;
    return DefaultTextStyle.merge(
      style: const TextStyle(shadows: [
        Shadow(blurRadius: 2, color: Color(0xE6000000)),
        Shadow(blurRadius: 6, color: Color(0x99000000)),
      ]),
      child: child,
    );
  }

  Widget _roomMessageAnimatedItem(Message message, Animation<double> animation, {bool removing = false}) {
    final curved = CurvedAnimation(parent: animation, curve: Curves.easeOutQuart, reverseCurve: Curves.easeInCubic);
    return SizeTransition(
      sizeFactor: curved,
      axisAlignment: -1,
      child: FadeTransition(
        opacity: curved,
        child: SlideTransition(
          position: Tween<Offset>(
            begin: removing ? const Offset(0, -0.16) : const Offset(0, 0.22),
            end: Offset.zero,
          ).animate(curved),
          child: _roomMessageItem(message),
        ),
      ),
    );
  }

  /// The comment tabs of the file (tabbed_messages_view.dart): the
  /// owner's one switch (chat_tabs_enabled, default off) puts the
  /// All / Chat / Games / Gift filter row above the list; off, it is
  /// one list. The strip wears the comments look: tabsFill behind
  /// it and the tabUnderline bar under the lit tab.
  bool _messageInTab(Message message) {
    final isGame = (message.kind ?? '').isNotEmpty ||
        message.type == 'game' ||
        message.text.contains('gameType');
    final isGift = message.type == 'gift' ||
        message.text.contains('Send a gift') ||
        message.text.contains('ارسل هدية') ||
        message.text == 'lucky_gift_winner';
    return switch (_commentTab) {
      1 => !isGame && !isGift,
      2 => isGame,
      3 => isGift,
      _ => true,
    };
  }

  Widget _commentTabsBar() {
    final stage = HL.roomStage;
    const titles = ['الكل', 'الدردشة', 'الألعاب', 'الهدية'];
    final row = Row(
      key: const ValueKey('room_comment_tabs'),
      mainAxisSize: MainAxisSize.min,
      children: [
        for (var i = 0; i < titles.length; i++)
          GestureDetector(
            onTap: () => setState(() => _commentTab = i),
            child: AnimatedContainer(
              duration: const Duration(milliseconds: 200),
              padding:
                  const EdgeInsets.symmetric(horizontal: 16, vertical: 4),
              decoration: BoxDecoration(
                border: _commentTab == i
                    ? Border(
                        bottom: BorderSide(
                          color: stage.tabUnderline ?? Colors.white,
                          width: 2,
                        ),
                      )
                    : null,
              ),
              child: Text(
                titles[i],
                style: TextStyle(
                  color: _commentTab == i ? Colors.white : Colors.white70,
                  fontSize: 12,
                  fontWeight: FontWeight.w500,
                  shadows: stage.inkHalo
                      ? const [
                          Shadow(blurRadius: 2, color: Color(0xE6000000)),
                          Shadow(blurRadius: 6, color: Color(0x99000000)),
                        ]
                      : null,
                ),
              ),
            ),
          ),
      ],
    );
    if (stage.commentsLook == 'zujaji') {
      return Container(
        height: 32,
        margin: const EdgeInsets.symmetric(horizontal: 12),
        child: RoomGlassSurface(
          fill: stage.tabsFill!,
          border: stage.commentBorder!,
          radius: 0,
          blur: stage.glassBlur,
          child: row,
        ),
      );
    }
    return Container(
      height: 32,
      margin: const EdgeInsets.symmetric(horizontal: 12),
      decoration: BoxDecoration(
        color: stage.tabsFill ?? Colors.black.withValues(alpha: 0.3),
      ),
      child: row,
    );
  }

  /// The comments list of the pack: 70% of the screen wide at the
  /// start side (the right in Arabic), its top fading out, the
  /// room rules as its first line when the owner wrote any.
  Widget _roomMessagesPanel() {
    final visible = _chatTabsEnabled
        ? _messages.where(_messageInTab).toList()
        : _messages;
    return LayoutBuilder(
      builder: (context, constraints) {
        final screenWidth = MediaQuery.sizeOf(context).width;
        final width = constraints.maxWidth.isFinite
            ? constraints.maxWidth.clamp(0.0, screenWidth * 0.7).toDouble()
            : screenWidth * 0.7;
        return Align(
          alignment: Alignment.centerRight,
          child: SizedBox(
            width: width,
            height: double.infinity,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                if (_chatTabsEnabled) ...[
                  _commentTabsBar(),
                  const SizedBox(height: 8),
                ],
                Expanded(
                  child: ListenableBuilder(
                    listenable: _roomMessagesController,
                    builder: (context, child) {
                      // The list top fades out once it is scrolled;
                      // at rest the rules line stays fully readable.
                      final scrolled = _roomMessagesController.hasClients &&
                          _roomMessagesController.offset > 10;
                      return ShaderMask(
                        shaderCallback: (rect) => LinearGradient(
                          begin: Alignment.topCenter,
                          end: Alignment.bottomCenter,
                          colors: const [Colors.transparent, Colors.white],
                          stops: [0.0, scrolled ? 0.08 : 0.0],
                        ).createShader(rect),
                        blendMode: BlendMode.dstIn,
                        child: child,
                      );
                    },
                    child: _chatTabsEnabled
                        ? ListView.builder(
                            controller: _roomMessagesController,
                            primary: false,
                            physics: const BouncingScrollPhysics(
                              parent: AlwaysScrollableScrollPhysics(),
                            ),
                            padding: EdgeInsets.zero,
                            itemCount: visible.length + 1,
                            itemBuilder: (context, index) {
                              if (index == 0) return _roomRulesLine();
                              return _roomMessageItem(visible[index - 1]);
                            },
                          )
                        : AnimatedList(
                            key: _roomAnimatedListKey,
                            controller: _roomMessagesController,
                            primary: false,
                            physics: const BouncingScrollPhysics(
                              parent: AlwaysScrollableScrollPhysics(),
                            ),
                            padding: EdgeInsets.zero,
                            initialItemCount: _messages.length + 1,
                            itemBuilder: (context, index, animation) {
                              if (index == 0) {
                                return SizeTransition(
                                  sizeFactor: CurvedAnimation(
                                      parent: animation,
                                      curve: Curves.easeOutQuart),
                                  axisAlignment: -1,
                                  child: _roomRulesLine(),
                                );
                              }
                              return _roomMessageAnimatedItem(
                                  _messages[index - 1], animation);
                            },
                          ),
                  ),
                ),
              ],
            ),
          ),
        );
      },
    );
  }

  /// The first line of the list: the owner's announcement / room
  /// rules in the grey 25% box with the app logo, as the pack
  /// draws it. No rules written, no line — nothing is invented.
  /// The owner may still tap it to edit the announcement.
  Widget _roomRulesLine() {
    final rules = _roomAnnouncement.trim();
    if (rules.isEmpty) return const SizedBox.shrink();
    final stage = HL.roomStage;
    final box = Container(
      padding: const EdgeInsets.all(4),
      margin: const EdgeInsets.all(4),
      decoration: BoxDecoration(
        color: stage.commentsLook == 'zujaji'
            ? Colors.transparent
            : stage.commentFill ?? _lineGrey,
        borderRadius: BorderRadius.circular(
            stage.commentsLook == 'classic' ? 3 : stage.commentRadius),
        border: stage.commentBorder == null
            ? null
            : Border.all(color: stage.commentBorder!, width: 1),
      ),
      child: Row(
        textDirection: TextDirection.rtl,
        crossAxisAlignment: CrossAxisAlignment.center,
        children: [
          ClipOval(
            child: Image.asset(
              'assets/images/app_icon2.png.PNG',
              width: 37,
              height: 37,
              fit: BoxFit.cover,
              errorBuilder: (_, __, ___) =>
                  const SizedBox(width: 37, height: 37),
            ),
          ),
          const SizedBox(width: 8),
          Expanded(
            child: Text(
              rules,
              style: const TextStyle(color: Colors.white, fontSize: 12),
            ),
          ),
        ],
      ),
    );
    return GestureDetector(
      onTap: _isRoomOwner ? _editRoomAnnouncement : null,
      child: stage.commentsLook == 'zujaji'
          ? Padding(
              padding: const EdgeInsets.all(4),
              child: RoomGlassSurface(
                fill: stage.commentFill!,
                border: stage.commentBorder!,
                radius: stage.commentRadius,
                blur: stage.glassBlur,
                child: box,
              ),
            )
          : box,
    );
  }

  Future<void> upgradeRoom(String roomId, int level) async {
    final normalizedRoomId = roomId.trim();
    if (normalizedRoomId.isEmpty) throw Exception('تعذر تحديد رقم الغرفة');
    if (level < 2 || level > 5) throw Exception('المستوى المطلوب غير صالح');
    final response = await http.post(
      Uri.parse('$_apiBase/rooms/${Uri.encodeComponent(normalizedRoomId)}/upgrade'),
      headers: _headers,
      body: jsonEncode({'level': level}),
    ).timeout(const Duration(seconds: 15));
    final dynamic data = jsonDecode(response.body);
    if (response.statusCode == 200 && data is Map && data['ok'] == true) {
      if (mounted && normalizedRoomId == _roomId) {
        setState(() => _roomLevel = (data['level'] as num?)?.toInt() ?? level);
      }
      return;
    }
    final error = data is Map ? (data['error'] ?? '').toString() : '';
    final serverMessage = data is Map ? (data['message'] ?? '').toString() : '';
    final message = serverMessage.isNotEmpty
        ? serverMessage
        : error == 'insufficient_funds'
            ? 'رصيد العملات غير كافٍ'
            : error == 'level_price_unavailable'
                ? 'سعر هذا المستوى لم يُحدد بعد'
                : error == 'room_level_not_higher'
                    ? 'الغرفة وصلت إلى هذا المستوى أو أعلى'
                    : 'تعذر تنفيذ الترقية، حاول مرة أخرى';
    throw Exception(message);
  }

  Future<void> _editRoomAnnouncement() async {
    if (!_isRoomOwner) {
      _showMessage('تعديل الإعلان متاح لمالك الغرفة فقط');
      return;
    }
    final controller = TextEditingController(text: _roomAnnouncement);
    final result = await showDialog<String>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        backgroundColor: _sheet,
        title: const Text('تعديل إعلان الغرفة', style: TextStyle(color: Colors.white, fontSize: 16)),
        content: TextField(
          controller: controller,
          autofocus: true,
          maxLength: 200,
          maxLines: 4,
          style: const TextStyle(color: Colors.white, fontSize: 13),
          decoration: const InputDecoration(hintText: 'اكتب الإعلان...', hintStyle: TextStyle(color: Colors.white54)),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(dialogContext), child: const Text('إلغاء')),
          FilledButton(onPressed: () => Navigator.pop(dialogContext, controller.text.trim()), child: const Text('حفظ')),
        ],
      ),
    );
    final announcement = result?.trim();
    controller.dispose();
    if (announcement == null || !mounted) return;
    try {
      final response = await http.patch(
        _announcementUri,
        headers: _headers,
        body: jsonEncode({'announcement': announcement}),
      ).timeout(const Duration(seconds: 10));
      final data = jsonDecode(response.body);
      if (response.statusCode == 200 && data is Map && data['ok'] == true) {
        if (mounted) {
          final savedAnnouncement = (data['announcement'] ?? announcement).toString();
          setState(() => _roomAnnouncement = savedAnnouncement);

        }
        _showMessage('تم تحديث إعلان الغرفة');
      } else {
        final message = data is Map ? (data['message'] ?? '').toString() : '';
        _showMessage(message.isNotEmpty ? message : response.statusCode == 403
            ? 'تعديل الإعلان متاح لمالك الغرفة فقط'
            : 'تعذر حفظ إعلان الغرفة، حاول مرة أخرى');
      }
    } catch (_) {
      if (mounted) _showMessage('تعذر الاتصال بالخادم، لم يتم حفظ الإعلان');
    }
  }


  Future<void> _openRoomTools() async {
    if (_roomId.isEmpty || widget.accessToken.isEmpty || !_roomDataReady) {
      _showMessage('انتظر حتى تكتمل بيانات الغرفة');
      return;
    }

    RoomToolsConfig.authToken = () => widget.accessToken;
    RoomToolsConfig.userId = () => _seatStateStore.currentUserId;
    final controller = RoomToolsController(
      roomId: _roomId,
      role: _isRoomOwner
          ? RoomRole.owner
          : (_amRoomModerator ? RoomRole.admin : RoomRole.member),
      micOpen: !_selfMicMuted,
      chatTabsEnabled: _chatTabsEnabled,
      actions: RoomToolsActions(
        counter: _showRoomCounter,
        pk: _openRoomBattleTools,
        salute: (ctx) {
          CannonService.instance.enterRoom(_roomId, widget.accessToken);
          showCannonSheet(ctx, roomId: _roomId, onSendGift: () => _openRoomGiftPicker());
        },
        onOpenGifts: () => _openRoomGiftPicker(),
        onMicToggle: (open) async {
          if (open == !_selfMicMuted) return true;
          return _toggleSelfMic();
        },
        clearChat: _clearRoomChatForEveryone,
        onChatTabsToggle: (enabled) async {
          try {
            final response = await http
                .post(
                  Uri.parse('$_apiBase/rooms/$_roomId/chat_tabs'),
                  headers: _headers,
                  body: jsonEncode({'status': enabled, 'enabled': enabled}),
                )
                .timeout(const Duration(seconds: 10));
            final payload = jsonDecode(response.body);
            if (response.statusCode == 200 &&
                payload is Map &&
                payload['ok'] == true) {
              if (mounted) {
                setState(() {
                  _chatTabsEnabled = enabled;
                  if (!enabled) _commentTab = 0;
                });
              }
              return true;
            }
          } catch (_) {}
          return false;
        },
        settings: _openRoomSettings,
        music: (ctx) {
          _musicController.myUserId = _seatStateStore.currentUserId;
          Navigator.of(ctx).push(MaterialPageRoute<void>(
            builder: (_) => MusicServerPage(
              apiBase: _apiBase,
              accessToken: widget.accessToken,
              controller: _musicController,
            ),
          ));
        },
        soundEffect: (ctx) => showRoomToolsMediaSheet(ctx),
        micMode: _changeRoomMicLayout,
        background: _openRoomSettings,
        visualEffect: (ctx) => _openRoomGiftPicker(initialCategory: 'trending'),
        redEnvelope: (ctx) => _openRoomGiftPicker(initialCategory: 'event'),
        games: _openRoomGames,
        lucky: (ctx) => _openRoomGiftPicker(initialCategory: 'lucky'),
        store: _openRoomWallet,
        activity: _openRoomActivity,
      ),
    );

    try {
      await showRoomToolsSheet(context, controller);
    } finally {
      controller.dispose();
    }
  }

  void _showRoomCounter(BuildContext host) {
    // The room counter is unavailable while the room is in PK mode.
    if (_pkVisualMode || _roomBattleActive) {
      _showMessage('لا يمكن تبديل وضع الغرفة في هذا الوقت');
      return;
    }
    if (_roomCounter != null) {
      _showMessage('العداد يعمل بالفعل؛ استخدم زر X لإيقافه');
      return;
    }
    const options = <(int, String)>[
      (0, 'التحكم اليدوي'),
      (60, '1 دقيقة'),
      (120, '2 دقيقة'),
      (180, '3 دقائق'),
      (240, '4 دقائق'),
      (300, '5 دقائق'),
      (600, '10 دقائق'),
      (900, '15 دقيقة'),
      (1200, '20 دقيقة'),
      (1800, '30 دقيقة'),
      (3600, '60 دقيقة'),
    ];
    final picker = FixedExtentScrollController(initialItem: 0);
    var selectedIndex = 0;
    showModalBottomSheet<void>(
      context: host,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (sheetContext) => StatefulBuilder(
        builder: (context, setSheetState) => Directionality(
          textDirection: TextDirection.rtl,
          child: SafeArea(
            top: false,
            child: Container(
              height: MediaQuery.sizeOf(context).height * .58,
              padding: const EdgeInsets.fromLTRB(18, 12, 18, 16),
              decoration: const BoxDecoration(
                color: _sheet,
                borderRadius: BorderRadius.vertical(top: Radius.circular(14)),
              ),
              child: Column(children: [
                Row(children: [
                  IconButton(
                    onPressed: () {
                      final sent = _seatSocket?.send({'type': 'get_room_counter_history'}) ?? false;
                      if (!sent) _showMessage('انتظر اتصال الغرفة لعرض السجل');
                    },
                    icon: const Icon(Icons.receipt_long_rounded, color: Colors.white70, size: 24),
                  ),
                  const Expanded(
                    child: Text('لوحة النتيجة', textAlign: TextAlign.center,
                      style: TextStyle(color: Colors.white, fontSize: 18, fontWeight: FontWeight.w900)),
                  ),
                  IconButton(
                    onPressed: () => _showRoomCounterHelp(context),
                    icon: const Icon(Icons.help_outline_rounded, color: Colors.white70, size: 25),
                  ),
                ]),
                const Spacer(),
                SizedBox(
                  height: 190,
                  child: ListWheelScrollView(
                    controller: picker,
                    itemExtent: 48,
                    diameterRatio: 1.8,
                    perspective: .003,
                    physics: const FixedExtentScrollPhysics(),
                    onSelectedItemChanged: (index) => setSheetState(() => selectedIndex = index),
                    children: [
                      for (var i = 0; i < options.length; i++)
                        Center(
                          child: Text(options[i].$2,
                            style: TextStyle(
                              color: selectedIndex == i ? Colors.white : Colors.white.withOpacity(.35),
                              fontSize: selectedIndex == i ? 22 : 17,
                              fontWeight: selectedIndex == i ? FontWeight.w900 : FontWeight.w600,
                            )),
                        ),
                    ],
                  ),
                ),
                const Spacer(),
                SizedBox(
                  width: double.infinity,
                  height: 54,
                  child: ElevatedButton(
                    onPressed: () async {
                      final selected = options[selectedIndex].$1;
                      Navigator.pop(sheetContext);
                      var durationSeconds = selected;
                      if (durationSeconds == 0) {
                        final minutes = await _askManualRoomCounterMinutes(host);
                        if (minutes == null) return;
                        durationSeconds = minutes * 60;
                      }
                      final sent = _seatSocket?.send({'type': 'start_room_counter', 'durationSeconds': durationSeconds}) ?? false;
                      if (!sent) _showMessage('انتظر اتصال الغرفة ثم حاول تشغيل العداد');
                    },
                    style: ElevatedButton.styleFrom(
                      backgroundColor: Colors.white,
                      foregroundColor: Colors.black,
                      elevation: 0,
                      shape: const StadiumBorder(),
                    ),
                    child: const Text('بدء', style: TextStyle(fontWeight: FontWeight.w900, fontSize: 15)),
                  ),
                ),
              ]),
            ),
          ),
        ),
      ),
    ).whenComplete(picker.dispose);
  }

  Future<int?> _askManualRoomCounterMinutes(BuildContext host) async {
    final controller = TextEditingController(text: '1');
    try {
      return await showDialog<int>(
        context: host,
        builder: (dialogContext) => Directionality(
          textDirection: TextDirection.rtl,
          child: AlertDialog(
            backgroundColor: _sheet,
            title: Text('التحكم اليدوي', style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w900)),
            content: TextField(
              controller: controller,
              autofocus: true,
              keyboardType: TextInputType.number,
              inputFormatters: [FilteringTextInputFormatter.digitsOnly],
              style: const TextStyle(color: Colors.white, fontSize: 20),
              decoration: const InputDecoration(
                labelText: 'مدة العداد بالدقائق',
                labelStyle: TextStyle(color: Colors.white70),
                helperText: 'من دقيقة واحدة إلى 60 دقيقة',
                helperStyle: TextStyle(color: Colors.white54),
              ),
            ),
            actions: [
              TextButton(onPressed: () => Navigator.pop(dialogContext), child: const Text('إلغاء')),
              ElevatedButton(
                onPressed: () {
                  final minutes = int.tryParse(controller.text.trim());
                  if (minutes == null || minutes < 1 || minutes > 60) return;
                  Navigator.pop(dialogContext, minutes);
                },
                child: const Text('تأكيد'),
              ),
            ],
          ),
        ),
      );
    } finally {
      controller.dispose();
    }
  }

  void _showRoomCounterHelp(BuildContext dialogContext) {
    showDialog<void>(
      context: dialogContext,
      builder: (context) => Directionality(
        textDirection: TextDirection.rtl,
        child: AlertDialog(
          backgroundColor: _sheet,
          title: Text('طريقة احتساب النتيجة', style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w900)),
          content: const Text(
            'بعد بدء العداد، تُضاف قيمة كل هدية إلى نتيجة مستلمها فوق المايك. يظهر الوقت المتبقي في الشريط البرتقالي، ويمكن إيقاف الجولة بزر X. عند انتهاء الوقت تُحفظ النتيجة في السجل وتبدأ الجولة التالية من الصفر.',
            style: TextStyle(color: Colors.white, height: 1.6),
          ),
          actions: [TextButton(onPressed: () => Navigator.pop(context), child: const Text('حسناً'))],
        ),
      ),
    );
  }

  void _showRoomCounterHistory(List<Map<String, dynamic>> records) {
    if (!mounted) return;
    showModalBottomSheet<void>(
      context: context,
      backgroundColor: _sheet,
      isScrollControlled: true,
      builder: (sheetContext) => Directionality(
        textDirection: TextDirection.rtl,
        child: SafeArea(
          child: SizedBox(
            height: MediaQuery.sizeOf(sheetContext).height * .55,
            child: Column(children: [
              Padding(
                padding: EdgeInsets.all(18),
                child: Text('سجل لوحة النتيجة', style: const TextStyle(color: Colors.white, fontSize: 18, fontWeight: FontWeight.w900)),
              ),
              Expanded(
                child: records.isEmpty
                    ? const Center(child: Text('لا توجد جولات سابقة', style: TextStyle(color: Colors.white70)))
                    : ListView.separated(
                        itemCount: records.length,
                        separatorBuilder: (_, __) => const Divider(color: Colors.white12, height: 1),
                        itemBuilder: (context, index) {
                          final record = records[index];
                          final startedAt = (record['startedAt'] as num?)?.toInt() ?? 0;
                          final date = startedAt > 0
                              ? DateTime.fromMillisecondsSinceEpoch(startedAt).toLocal().toString().substring(0, 16)
                              : '—';
                          final seconds = (record['durationSeconds'] as num?)?.toInt() ?? 0;
                          final coins = (record['totalCoins'] as num?)?.toInt() ?? 0;
                          final members = (record['participantCount'] as num?)?.toInt() ?? 0;
                          return ListTile(
                            leading: Icon(Icons.emoji_events_rounded, color: _gold),
                            title: Text(date, style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w800)),
                            subtitle: Text('المدة: ${(seconds / 60).round()} دقيقة • المشاركون: $members',
                              style: const TextStyle(color: Colors.white70, fontSize: 12)),
                            trailing: Text(coins.toString(), style: const TextStyle(color: Color(0xFFFFA431), fontWeight: FontWeight.w900)),
                          );
                        },
                      ),
              ),
            ]),
          ),
        ),
      ),
    );
  }

  Widget _roomCounterBanner() {
    final counter = _roomCounter;
    if (counter == null) return const SizedBox.shrink();
    final endsAt = (counter['endsAt'] as num?)?.toInt() ?? 0;
    final remaining = ((endsAt - _roomCounterNow) / 1000).ceil().clamp(0, 3600);
    final minutes = (remaining ~/ 60).toString().padLeft(2, '0');
    final seconds = (remaining % 60).toString().padLeft(2, '0');
    return Positioned(
      top: MediaQuery.paddingOf(context).top + 76,
      left: 10,
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 5),
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(20),
          color: Colors.black.withValues(alpha: 0.25),
        ),
        child: Directionality(
          textDirection: TextDirection.ltr,
          child: Row(mainAxisSize: MainAxisSize.min, children: [
          InkWell(
            onTap: () {
              final sent = _seatSocket?.send({'type': 'stop_room_counter'}) ?? false;
              if (!sent) _showMessage('تعذر إيقاف العداد، تحقق من اتصال الغرفة');
            },
            borderRadius: BorderRadius.circular(20),
            child: Container(
              width: 23, height: 23,
              decoration: BoxDecoration(color: Colors.black.withValues(alpha: 0.25), shape: BoxShape.circle),
              child: const Icon(Icons.close_rounded, color: Colors.white, size: 17),
            ),
          ),
          const SizedBox(width: 7),
          Text('$minutes:$seconds', style: const TextStyle(color: Colors.white, fontSize: 15, fontWeight: FontWeight.w900)),
          const SizedBox(width: 5),
          const Text('جاري', style: TextStyle(color: Colors.white, fontSize: 11, fontWeight: FontWeight.w800)),
          ]),
        ),
      ),
    );
  }

  String get _pkTimerLabel {
    final remaining = _roomBattleActive && _pkEndsAt != null
        ? ((_pkEndsAt!.millisecondsSinceEpoch - _pkNowMs) / 1000).ceil().clamp(0, 7200).toInt()
        : _pkDurationMinutes * 60;
    final minutes = (remaining ~/ 60).toString().padLeft(2, '0');
    final seconds = (remaining % 60).toString().padLeft(2, '0');
    return '$minutes:$seconds';
  }

  void _syncPkTicker() {
    _pkTicker?.cancel();
    if (!_roomBattleActive) return;
    _pkTicker = Timer.periodic(const Duration(seconds: 1), (_) {
      if (mounted) setState(() => _pkNowMs = DateTime.now().millisecondsSinceEpoch);
    });
  }

  void _applyPkBattleScores(Map<String, dynamic> data) {
    final rawUsers = data['userScores'];
    final users = <String, int>{};
    if (rawUsers is Map) {
      rawUsers.forEach((key, value) {
        final score = value is num ? value.toInt() : int.tryParse(value?.toString() ?? '');
        if (score != null && score > 0) users[key.toString()] = score;
      });
    }
    setState(() {
      _pkBlueScore = (data['blueScore'] as num?)?.toInt() ?? 0;
      _pkRedScore = (data['redScore'] as num?)?.toInt() ?? 0;
      _pkUserScores = users;
    });
  }

  void _applyPkBattleState(Map<String, dynamic> data) {
    final endsAtValue = data['endsAt']?.toString();
    final parsedEndsAt = endsAtValue == null || endsAtValue.isEmpty
        ? null
        : DateTime.tryParse(endsAtValue)?.toLocal();
    setState(() {
      _roomBattleTeamMode = data['teamMode'] == true;
      _roomBattleActive = data['active'] == true;
      _pkVisualMode = _roomBattleTeamMode;
      _pkStarted = _roomBattleActive;
      _pkEndsAt = parsedEndsAt;
      final durationSeconds = (data['durationSeconds'] as num?)?.toInt();
      if (_roomBattleActive && durationSeconds != null && durationSeconds > 0) {
        _pkDurationMinutes = (durationSeconds ~/ 60).clamp(1, 120).toInt();
      } else if (!_pkDurationOptions.contains(_pkDurationMinutes)) {
        _pkDurationMinutes = _pkDefaultDurationMinutes;
      }
      _pkNowMs = DateTime.now().millisecondsSinceEpoch;
    });
    if (data.containsKey('userScores') || data.containsKey('blueScore') || data.containsKey('redScore')) {
      _applyPkBattleScores(data);
    }
    _syncPkTicker();
  }

  Future<void> _loadInitialPkState() async {
    await _loadPkSettings();
    await _loadRoomBattleState();
  }

  Future<void> _loadPkSettings() async {
    try {
      final response = await http.get(Uri.parse('$_apiBase/pk/settings'))
          .timeout(const Duration(seconds: 10));
      if (response.statusCode != 200) return;
      final decoded = jsonDecode(response.body);
      if (decoded is! Map || decoded['ok'] != true || decoded['settings'] is! Map) return;
      final settings = Map<String, dynamic>.from(decoded['settings'] as Map);
      final rawOptions = settings['durationOptions'];
      final options = rawOptions is List
          ? (rawOptions.map((value) => value is num ? value.toInt() : int.tryParse(value.toString()))
              .whereType<int>().where((value) => value >= 1 && value <= 120).toSet().toList()..sort())
          : <int>[5, 15, 30, 120];
      if (!mounted) return;
      setState(() {
        _pkEnabled = settings['enabled'] != false;
        _pkChallengeTitle = (settings['challengeTitle'] ?? 'تحدي PK').toString();
        _pkSquareMediaUrl = (settings['mediaUrl'] ?? '').toString();
        _pkSquareMediaType = (settings['mediaType'] ?? '').toString().toLowerCase();
        _pkShowChallengeTitle = settings['showChallengeTitle'] != false;
        _pkShowStartText = settings['showStartText'] != false;
        _pkShowTimer = settings['showTimer'] != false;
        _pkStartMediaUrl = (settings['startMediaUrl'] ?? '').toString();
        _pkStartMediaType = (settings['startMediaType'] ?? '').toString().toLowerCase();
        _pkStartShowDurationSeconds = ((settings['startShowDurationSeconds'] as num?)?.toInt() ?? 3).clamp(1, 30).toInt();
        _pkStartHideDurationSeconds = ((settings['startHideDurationSeconds'] as num?)?.toDouble() ?? 0.5).clamp(0, 5).toDouble();
        _pkSquareRadius = ((settings['squareRadius'] as num?)?.toDouble() ?? 26).clamp(0, 48).toDouble();
        _pkSquareWidthPercent = ((settings['squareWidthPercent'] as num?)?.toDouble() ?? 100).clamp(50, 100).toDouble();
        _pkSquareHeight = ((settings['squareHeight'] as num?)?.toDouble() ?? 284).clamp(240, 500).toDouble();
        _pkMediaOpacity = (((settings['mediaOpacity'] as num?)?.toDouble() ?? 85) / 100).clamp(0, 1).toDouble();
        _normalMicBorderColor = (settings['normalMicBorderColor'] ?? '#FFFFFF').toString();
        _normalMicBorderWidth = ((settings['normalMicBorderWidth'] as num?)?.toDouble() ?? 1.5).clamp(0, 8).toDouble();
        _normalMicFillColor = (settings['normalMicFillColor'] ?? '#FFFFFF').toString();
        _normalMicFillOpacity = (((settings['normalMicFillOpacity'] as num?)?.toDouble() ?? 14) / 100).clamp(0, 1).toDouble();
        _pkMicBorderColor = (settings['pkMicBorderColor'] ?? '#FFFFFF').toString();
        _pkMicBorderWidth = ((settings['pkMicBorderWidth'] as num?)?.toDouble() ?? 2.4).clamp(0, 8).toDouble();
        _pkMicFillColor = (settings['pkMicFillColor'] ?? '#FFFFFF').toString();
        _pkMicFillOpacity = (((settings['pkMicFillOpacity'] as num?)?.toDouble() ?? 12) / 100).clamp(0, 1).toDouble();
        _pkBlueMicBorderColor = (settings['pkBlueMicBorderColor'] ?? '#258BFF').toString();
        _pkRedMicBorderColor = (settings['pkRedMicBorderColor'] ?? '#FF4B5C').toString();
        _micStyleSvgaUrl = (settings['micCircleSvgaUrl'] ?? '').toString();
        _micChairSvgaUrl = (settings['micChairSvgaUrl'] ?? '').toString();
        _micLockSvgaUrl = (settings['micLockSvgaUrl'] ?? '').toString();
        _micCircleScale = ((settings['micCircleScale'] as num?)?.toDouble() ?? 100).clamp(50, 150).toDouble();
        _micChairScale = ((settings['micChairScale'] as num?)?.toDouble() ?? 100).clamp(50, 150).toDouble();
        _micLockScale = ((settings['micLockScale'] as num?)?.toDouble() ?? 100).clamp(50, 150).toDouble();
        _micCircleClarity = ((settings['micCircleClarity'] as num?)?.toDouble() ?? 100).clamp(50, 150).toDouble();
        _micChairClarity = ((settings['micChairClarity'] as num?)?.toDouble() ?? 100).clamp(50, 150).toDouble();
        _micLockClarity = ((settings['micLockClarity'] as num?)?.toDouble() ?? 100).clamp(50, 150).toDouble();
        _micCircleOpacity = ((settings['micCircleOpacity'] as num?)?.toDouble() ?? 100).clamp(0, 100).toDouble();
        _micChairOpacity = ((settings['micChairOpacity'] as num?)?.toDouble() ?? 100).clamp(0, 100).toDouble();
        _micLockOpacity = ((settings['micLockOpacity'] as num?)?.toDouble() ?? 100).clamp(0, 100).toDouble();
        _pkDurationOptions = options.isEmpty ? <int>[5, 15, 30, 120] : options;
        final defaultDuration = (settings['defaultDurationMinutes'] as num?)?.toInt() ?? 5;
        _pkDefaultDurationMinutes = _pkDurationOptions.contains(defaultDuration) ? defaultDuration : _pkDurationOptions.first;
        if (_pkDurationOptions.contains(defaultDuration) && !_roomBattleActive) {
          _pkDurationMinutes = defaultDuration;
        } else if (!_pkDurationOptions.contains(_pkDurationMinutes) && !_roomBattleActive) {
          _pkDurationMinutes = _pkDurationOptions.first;
        }
      });
    } catch (error) {
      debugPrint('[room-pk] settings load failed: $error');
    }
  }

  Widget? _buildPkSquareAnimation() {
    if (!_pkSquareMediaUrl.startsWith('https://')) return null;
    if (_pkSquareMediaType == 'svga') {
      return SVGAEasyPlayer(
        key: ValueKey('pk-square-svga-$_pkSquareMediaUrl'),
        resUrl: _pkSquareMediaUrl,
        // Stretch the uploaded SVGA to the admin-configured PK square bounds.
        fit: BoxFit.fill,
        loops: true,
        volume: 0,
        muted: true,
      );
    }
    if (_pkSquareMediaType == 'gif') {
      return GifView.network(
        _pkSquareMediaUrl,
        key: ValueKey('pk-square-gif-$_pkSquareMediaUrl'),
        width: double.infinity,
        height: double.infinity,
        fit: BoxFit.fill,
        frameRate: 24,
        autoPlay: true,
        loop: true,
      );
    }
    return null;
  }

  Widget? _buildPkStartAnimation() {
    if (!_pkStartMediaUrl.startsWith('https://')) return null;
    if (_pkStartMediaType == 'svga') {
      return SizedBox(width: 240, height: 120, child: SVGAEasyPlayer(key: ValueKey('pk-start-svga-$_pkStartMediaUrl'), resUrl: _pkStartMediaUrl, fit: BoxFit.contain, loops: true, volume: 0, muted: true));
    }
    if (_pkStartMediaType == 'gif') {
      return GifView.network(_pkStartMediaUrl, key: ValueKey('pk-start-gif-$_pkStartMediaUrl'), width: 240, height: 120, fit: BoxFit.contain, frameRate: 24, autoPlay: true, loop: true);
    }
    return null;
  }

  Future<void> _loadRoomBattleState() async {
    if (_roomId.isEmpty || widget.accessToken.isEmpty) return;
    try {
      final response = await http.get(_roomBattleUri, headers: _headers)
          .timeout(const Duration(seconds: 10));
      if (response.statusCode != 200) return;
      final decoded = jsonDecode(response.body);
      if (mounted && decoded is Map && decoded['ok'] == true) {
        _applyPkBattleState(Map<String, dynamic>.from(decoded));
      }
    } catch (error) {
      debugPrint('[room-pk] state load failed: $error');
    }
  }

  Future<void> _submitRoomBattleAction(String action) async {
    if (!mounted || _pkActionBusy || _roomId.isEmpty) return;
    // إغلاق PK يعيد شكل المايكات محلياً فور الضغط، دون انتظار استجابة الشبكة.
    final previousPkState = (
      teamMode: _roomBattleTeamMode,
      visualMode: _pkVisualMode,
      active: _roomBattleActive,
      started: _pkStarted,
      endsAt: _pkEndsAt,
    );
    setState(() {
      _pkActionBusy = true;
      if (action == 'end') {
        _roomBattleTeamMode = false;
        _pkVisualMode = false;
        _roomBattleActive = false;
        _pkStarted = false;
        _pkEndsAt = null;
      }
    });
    if (action == 'end') _syncPkTicker();
    try {
      final response = await http.post(
        _roomBattleUri,
        headers: _headers,
        body: jsonEncode({
          'action': action,
          if (action == 'start' || action == 'prepare') 'durationMinutes': _pkDurationMinutes,
        }),
      ).timeout(const Duration(seconds: 15));
      final decoded = jsonDecode(response.body);
      if (response.statusCode < 200 || response.statusCode >= 300 || decoded is! Map || decoded['ok'] != true) {
        final code = decoded is Map ? (decoded['error'] ?? '').toString() : '';
        final message = code == 'room_moderator_permission_required'
            ? 'بدء تحدي PK متاح للمالك والمشرفين فقط'
            : code == 'invalid_battle_duration'
                ? 'مدة تحدي PK غير صحيحة'
                : 'تعذر تنفيذ تحدي PK، حاول مرة أخرى';
        if (mounted) {
          _showMessage(message);
          if (action == 'end') {
            setState(() {
              _roomBattleTeamMode = previousPkState.teamMode;
              _pkVisualMode = previousPkState.visualMode;
              _roomBattleActive = previousPkState.active;
              _pkStarted = previousPkState.started;
              _pkEndsAt = previousPkState.endsAt;
            });
            _syncPkTicker();
          }
        }
        return;
      }
      if (mounted) {
        _applyPkBattleState(Map<String, dynamic>.from(decoded));
        // استجابة الإغلاق تحتوي الحالة النهائية؛ لا نؤخرها بطلب GET إضافي.
        if (action != 'end') await _loadRoomBattleState();
      }
    } catch (_) {
      if (mounted) {
        _showMessage('تعذر الاتصال بالخادم، لم يتم تغيير حالة PK');
        if (action == 'end') {
          setState(() {
            _roomBattleTeamMode = previousPkState.teamMode;
            _pkVisualMode = previousPkState.visualMode;
            _roomBattleActive = previousPkState.active;
            _pkStarted = previousPkState.started;
            _pkEndsAt = previousPkState.endsAt;
          });
          _syncPkTicker();
        }
      }
    } finally {
      if (mounted) setState(() => _pkActionBusy = false);
    }
  }

  void _startRoomBattle() {
    if (!mounted || !_pkEnabled || _pkStartingCountdown || _roomBattleActive || _pkActionBusy) return;
    // START is an independent visual cue. Its display/fade never delays PK start.
    setState(() { _pkStartingCountdown = true; _pkStartHiding = false; });
    _pkStartCountdownTimer?.cancel();
    _pkStartCountdownTimer = Timer(Duration(seconds: _pkStartShowDurationSeconds), () {
      if (!mounted) return;
      if (_pkStartHideDurationSeconds <= 0) {
        setState(() { _pkStartingCountdown = false; _pkStartHiding = false; });
        return;
      }
      setState(() => _pkStartHiding = true);
      _pkStartCountdownTimer = Timer(Duration(milliseconds: (_pkStartHideDurationSeconds * 1000).round()), () {
        if (!mounted) return;
        setState(() { _pkStartingCountdown = false; _pkStartHiding = false; });
      });
    });
    unawaited(_submitRoomBattleAction('start'));
  }

  void _openRoomBattleTools(BuildContext host) {
    showPkSheet(
      host,
      isPkVisualMode: _pkVisualMode,
      isPkActive: _roomBattleActive,
      selectedDurationMinutes: _pkDurationMinutes,
      onDurationChanged: (minutes) {
        if (!mounted || _roomBattleActive || !_pkDurationOptions.contains(minutes)) return;
        setState(() => _pkDurationMinutes = minutes);
      },
      // زر «بدأ» يبدأ الجولة فعلياً فوراً؛ لا يمر بمرحلة prepare.
      // عند وجود جولة نشطة يتحول نفس الزر إلى إيقاف PK.
      onToggle: () {
        if (_pkVisualMode) {
          unawaited(_submitRoomBattleAction('end'));
        } else {
          _startRoomBattle();
        }
      },
      onReset: () => unawaited(_submitRoomBattleAction('reset')),
      durationOptions: _pkDurationOptions,
      challengeTitle: _pkShowChallengeTitle ? _pkChallengeTitle : '',
    );
  }

  Future<List<Map<String, dynamic>>> _loadRoomGames() async {
    final response = await http.get(Uri.parse('$_apiBase/games/catalog'))
        .timeout(const Duration(seconds: 12));
    if (response.statusCode != 200) {
      throw StateError('games_catalog_http_${response.statusCode}');
    }
    final payload = jsonDecode(response.body);
    if (payload is! Map || payload['ok'] != true || payload['games'] is! List) {
      throw StateError('games_catalog_invalid_response');
    }
    return (payload['games'] as List)
        .whereType<Map>()
        .map((game) => Map<String, dynamic>.from(game))
        .where((game) => game['id'] is String && game['name'] is String && game['url'] is String)
        // Only games with a wired launcher are shown; catalog entries
        // without one must not appear as tappable "coming soon" cards.
        .where((game) => const {
              '4bcb9b74-3c87-4d9e-9f26-2b61c9a5f841',
              'f21d2c7a-8f1b-4d72-9a63-5c8f7e1d4b90',
              '7c9a2f31-6e84-4b12-9d57-2f6a8c1e4b90',
              'd29d70c8-5a8f-4e61-9a32-6c0b4f7d8e21',
            }.contains(game['id']))
        .toList(growable: false);
  }

  Future<String> _createRegisteredGameSession(String gameId) async {
    final response = await http.post(
      Uri.parse('$_apiBase/game/auth'),
      headers: {'Content-Type': 'application/json', 'Authorization': 'Bearer ${widget.accessToken}'},
      body: jsonEncode({'gameId': gameId}),
    ).timeout(const Duration(seconds: 12));
    Map<String, dynamic> payload = {};
    try { payload = jsonDecode(response.body) as Map<String, dynamic>; } catch (_) {}
    if (response.statusCode != 201 || payload['ok'] != true || payload['sessionToken'] is! String) {
      throw StateError((payload['error'] ?? 'game_session_failed').toString());
    }
    return payload['sessionToken'] as String;
  }

  Future<void> _launchRoomGame(BuildContext host, Map<String, dynamic> game) async {
    if (!host.mounted) return;
    final id = (game['id'] ?? '').toString();
    try {
      if (id == '4bcb9b74-3c87-4d9e-9f26-2b61c9a5f841') {
        showFoodWheelGame(host, api: HttpFoodWheelApi(accessToken: widget.accessToken));
      } else if (id == 'f21d2c7a-8f1b-4d72-9a63-5c8f7e1d4b90') {
        await showChickenRoadGame(host, sessionToken: _createRegisteredGameSession(id));
      } else if (id == '7c9a2f31-6e84-4b12-9d57-2f6a8c1e4b90') {
        await showCrashRocketGame(host, sessionToken: _createRegisteredGameSession(id));
      } else if (id == 'd29d70c8-5a8f-4e61-9a32-6c0b4f7d8e21') {
        await showPenaltyNationsGame(host, sessionToken: _createRegisteredGameSession(id));
      } else {
        showCenteredNotification(host, const SnackBar(content: Text('هذه اللعبة غير متاحة داخل التطبيق.')));
      }
    } catch (_) {
      if (host.mounted) {
        showCenteredNotification(host, SnackBar(content: Text('تعذر فتح ${game['name']} داخل التطبيق.')));
      }
    }
  }

  Widget _roomGameCard(BuildContext sheetContext, BuildContext host, Map<String, dynamic> game) {
    final id = (game['id'] ?? '').toString();
    final name = (game['name'] ?? '').toString();
    final subtitle = id == '4bcb9b74-3c87-4d9e-9f26-2b61c9a5f841'
        ? 'لعبة داخل الغرفة'
        : id == 'd29d70c8-5a8f-4e61-9a32-6c0b4f7d8e21'
            ? 'قيد تجهيز خادم اللعبة'
            : 'رهان حقيقي من محفظة Happy Live';
    final icon = id == '4bcb9b74-3c87-4d9e-9f26-2b61c9a5f841'
        ? Icons.casino_rounded
        : id == 'f21d2c7a-8f1b-4d72-9a63-5c8f7e1d4b90'
            ? Icons.directions_run_rounded
            : id == '7c9a2f31-6e84-4b12-9d57-2f6a8c1e4b90'
                ? Icons.rocket_launch_rounded
                : id == 'd29d70c8-5a8f-4e61-9a32-6c0b4f7d8e21'
                    ? Icons.sports_soccer_rounded
                    : Icons.sports_esports_rounded;
    final iconUrl = (game['iconUrl'] ?? '').toString();
    return Padding(
      padding: const EdgeInsets.only(bottom: 8),
      child: Material(
        color: Colors.transparent,
        child: InkWell(
          borderRadius: BorderRadius.circular(12),
          onTap: () {
            Navigator.of(sheetContext).pop();
            unawaited(_launchRoomGame(host, game));
          },
          child: Container(
            width: double.infinity,
            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 15),
            decoration: BoxDecoration(
              color: Colors.white.withValues(alpha: 0.08),
              borderRadius: BorderRadius.circular(12),
            ),
            child: Row(
              children: [
                const Icon(Icons.chevron_left_rounded, color: Colors.white54),
                const Spacer(),
                Expanded(
                  flex: 7,
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.end,
                    children: [
                      Text(name, textAlign: TextAlign.right,
                          style: const TextStyle(color: Colors.white, fontSize: 15, fontWeight: FontWeight.w800)),
                      const SizedBox(height: 4),
                      Text(subtitle, textAlign: TextAlign.right,
                          style: const TextStyle(color: Colors.white60, fontSize: 11)),
                    ],
                  ),
                ),
                const SizedBox(width: 12),
                iconUrl.isNotEmpty
                    ? ClipRRect(
                        borderRadius: BorderRadius.circular(8),
                        child: Image.network(iconUrl, width: 30, height: 30, fit: BoxFit.cover,
                            errorBuilder: (_, __, ___) => Icon(icon, color: Colors.white, size: 30)),
                      )
                    : Icon(icon, color: Colors.white, size: 30),
              ],
            ),
          ),
        ),
      ),
    );
  }

  void _openRoomGames(BuildContext host) {
    final gamesFuture = _loadRoomGames();
    showModalBottomSheet<void>(
      context: host,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (sheetContext) => Directionality(
        textDirection: TextDirection.rtl,
        child: Container(
          height: MediaQuery.sizeOf(sheetContext).height * .78,
          padding: EdgeInsets.fromLTRB(16, 18, 16, MediaQuery.paddingOf(sheetContext).bottom + 12),
          decoration: const BoxDecoration(
            color: _sheet,
            borderRadius: BorderRadius.vertical(top: Radius.circular(14)),
          ),
          child: Column(
            children: [
              const Text('مركز الألعاب', style: TextStyle(color: Colors.white, fontSize: 18, fontWeight: FontWeight.w700)),
              const SizedBox(height: 12),
              Expanded(
                child: FutureBuilder<List<Map<String, dynamic>>>(
                  future: gamesFuture,
                  builder: (context, snapshot) {
                    if (snapshot.connectionState != ConnectionState.done) {
                      return const Center(child: CircularProgressIndicator(color: _gold));
                    }
                    if (snapshot.hasError) {
                      return Center(child: Column(mainAxisSize: MainAxisSize.min, children: [
                        const Text('تعذر تحميل قائمة الألعاب من الخادم', style: TextStyle(color: Colors.white70)),
                        const SizedBox(height: 10),
                        TextButton(onPressed: () { Navigator.of(sheetContext).pop(); _openRoomGames(host); },
                            child: const Text('إعادة المحاولة')),
                      ]));
                    }
                    final games = snapshot.data ?? const <Map<String, dynamic>>[];
                    if (games.isEmpty) {
                      return const Center(child: Text('لا توجد ألعاب مفعّلة حالياً', style: TextStyle(color: Colors.white70)));
                    }
                    return ListView.builder(
                      itemCount: games.length,
                      itemBuilder: (_, index) => _roomGameCard(sheetContext, host, games[index]),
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

  Future<void> _openRoomSettings(BuildContext host) async {
    await Navigator.of(host).push(
      MaterialPageRoute<void>(
        builder: (_) => RoomSettingsPage(
          c: RoomSettingsController(
            api: MyWorkersApi(roomId: _roomId, accessToken: widget.accessToken),
          ),
          onCoverChanged: _applyRoomCoverUpdate,
        ),
      ),
    );
    if (mounted) await _refreshSeats();
  }

  Future<void> _changeRoomMicLayout(BuildContext host) async {
    final selected = await showMicCountSheet(host, currentId: _micLayoutId);
    if (selected == null || selected == _micLayoutId || !host.mounted) return;
    final layout = micLayoutById(selected);
    final settings = RoomSettingsController(
      api: MyWorkersApi(roomId: _roomId, accessToken: widget.accessToken),
    );
    try {
      await settings.load();
      await settings.setMicLayout(layout.id, layout.count);
      await _refreshSeats();
      if (host.mounted) _showMessage('تم تحديث عدد المقاعد');
    } catch (_) {
      if (host.mounted) _showMessage('تعذر حفظ عدد المقاعد');
    } finally {
      settings.dispose();
    }
  }

  void _openRoomWallet(BuildContext host) {
    Navigator.of(host).push(MaterialPageRoute<void>(
      builder: (_) => WalletPage(apiBase: _apiBase, accessToken: widget.accessToken),
    ));
  }

  void _openRoomActivity(BuildContext host) {
    showModalBottomSheet<void>(
      context: host,
      backgroundColor: _sheet,
      builder: (sheetContext) => Directionality(
        textDirection: TextDirection.rtl,
        child: SafeArea(
          child: Padding(
            padding: const EdgeInsets.all(20),
            child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text('نشاط الغرفة', style: const TextStyle(color: Colors.white, fontSize: 18, fontWeight: FontWeight.w900)),
              const SizedBox(height: 14),
              _roomActivityLine('مستوى الغرفة', '$_roomExperienceLevel'),
              _roomActivityLine('نقاط الخبرة', _roomExperienceExp.toString()),
              _roomActivityLine('خبرة اليوم', _roomDailyExperienceExp.toString()),
              _roomActivityLine('عدد الحضور', _audienceCount.toString()),
              _roomActivityLine('عدد المقاعد', _micCount.toString()),
            ]),
          ),
        ),
      ),
    );
  }

  Widget _roomActivityLine(String label, String value) => Padding(
    padding: const EdgeInsets.symmetric(vertical: 7),
    child: Row(children: [
      Expanded(child: Text(label, style: const TextStyle(color: Colors.white70))),
      Text(value, style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w800)),
    ]),
  );

  void _clearRoomChatLocally() {
    final listState = _roomAnimatedListKey.currentState;
    if (listState == null) {
      if (mounted) {
        setState(() {
          _messages.clear();
          _messageIds.clear();
          _messageIdentities.clear();
        });
      } else {
        _messages.clear();
        _messageIds.clear();
        _messageIdentities.clear();
      }
      return;
    }
    for (var index = _messages.length - 1; index >= 0; index--) {
      final message = _messages.removeAt(index);
      listState.removeItem(
        index + 1,
        (context, animation) => _roomMessageAnimatedItem(message, animation, removing: true),
        duration: const Duration(milliseconds: 140),
      );
    }
    _messageIds.clear();
    _messageIdentities.clear();
  }

  Future<void> _clearRoomChatForEveryone(BuildContext host) async {
    if (!_isRoomOwner && !_amRoomModerator) {
      _showMessage('مسح الدردشة متاح لمالك الغرفة والمشرفين فقط');
      return;
    }
    try {
      final response = await http.delete(_messagesUri, headers: _headers)
          .timeout(const Duration(seconds: 10));
      final payload = jsonDecode(response.body);
      if (response.statusCode == 200 && payload is Map && payload['ok'] == true) {
        _clearRoomChatLocally();
        if (host.mounted) _showMessage('تم مسح دردشة الغرفة للجميع');
        return;
      }
      final message = payload is Map ? (payload['message'] ?? '').toString() : '';
      if (host.mounted) _showMessage(message.isNotEmpty ? message : 'تعذر مسح دردشة الغرفة');
    } catch (_) {
      if (host.mounted) _showMessage('تعذر الاتصال بالخادم، لم يتم مسح الدردشة');
    }
  }

  // PK overflow microphones form a fixed first-come queue (13, 14, 15...).
  // A user who has joined this queue cannot hop between its seats.
  void _selectPkOverflowQueueSeat(int tappedSeatNumber) {
    if (tappedSeatNumber <= 12) {
      _selectSeat(tappedSeatNumber);
      return;
    }

    if (_mySeat != null && _mySeat! > 12) {
      _showMessage('أنت في الطابور بالفعل، لا يمكنك التنقل بين مايكاته');
      return;
    }

    // The overflow row is interactive: join the exact seat the user tapped.
    // Do not silently redirect the tap to the first available queue seat.
    final selectedSeat = _seatStateStore.seats[tappedSeatNumber];
    final seatFromSnapshot = _seats.cast<Map<String, dynamic>?>().firstWhere(
      (seat) => seat?['seatNumber'] == tappedSeatNumber,
      orElse: () => null,
    );
    final occupied = selectedSeat?.occupied == true ||
        (seatFromSnapshot?['userId'] ?? '').toString().trim().isNotEmpty;
    final locked = selectedSeat?.isLocked == true ||
        seatFromSnapshot?['isLocked'] == true ||
        seatFromSnapshot?['locked'] == true;

    if (occupied) {
      _showMessage('هذا المايك مشغول، اختر مايكًا فارغًا');
      return;
    }
    if (locked) {
      _showMessage('هذا المايك مقفل');
      return;
    }
    if (_pendingSeatNumbers.contains(tappedSeatNumber) ||
        selectedSeat?.isPending == true) {
      return;
    }

    unawaited(_selectSeat(tappedSeatNumber));
  }

  Future<void> _selectSeat(int seatNumber) async {
    if (!_voiceEnabled) {
      _showMessage('خدمة الصوت متوقفة حاليًا من إدارة التطبيق');
      return;
    }
    if (_isBannedFromRoom) {
      _showMessage('أنت محظور من استخدام المايك في هذه الغرفة');
      return;
    }

    if (_seatStateStore.seats[seatNumber]?.isLocked == true) {
      _showMessage('هذا المايك مقفل');
      return;
    }
    final tapTimer = Stopwatch()..start();
    final command = _seatStateStore.beginOptimisticMove(seatNumber);
    if (command == null) return;
    _seatMoveTimers[command.version] = tapTimer;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      debugPrint('[SeatLatency] optimistic_avatar_frame_ms=${(tapTimer.elapsedMicroseconds / 1000).toStringAsFixed(2)} version=${command.version}');
    });

    final socket = _seatSocket;
    if (socket != null && socket.isConnected &&
        socket.sendMove(from: command.from, to: command.to, version: command.version)) {
      return;
    }

    // Short reconnect fallback. The Worker forwards this mutation to the
    // same room Durable Object; the move itself is never committed in D1.
    try {
      final response = await http.post(
        _seatsUri,
        headers: _headers,
        body: jsonEncode({'seatNumber': command.to, 'version': command.version}),
      ).timeout(const Duration(seconds: 8));
      final data = jsonDecode(response.body);
      final fallbackTimer = _seatMoveTimers.remove(command.version);
      if (fallbackTimer != null) {
        debugPrint('[SeatLatency] http_fallback_ack_ms=${(fallbackTimer.elapsedMicroseconds / 1000).toStringAsFixed(2)} version=${command.version}');
      }
      final hasSnapshot = data is Map && data['seats'] is List;
      if (!hasSnapshot) {
        _seatStateStore.rollbackAfterDisconnect(command.version);
        await _refreshSeats();
        _showMessage('تعذر تأكيد تغيير المايك، تمت مزامنة الغرفة');
        return;
      }
      final accepted = response.statusCode == 200 && data['ok'] == true;
      final rawSeats = data['seats'] as List;
      final isLatest = _seatStateStore.isLatest(command.version);
      _seatStateStore.resolveMove(
        version: command.version,
        accepted: accepted,
        serverSeats: rawSeats,
        serverMySeat: data['mySeat'] is num ? (data['mySeat'] as num).toInt() : null,
      );
      if (isLatest) {
        _applyRealtimeSeatSnapshot(
          rawSeats,
          mySeat: data['mySeat'] is num ? (data['mySeat'] as num).toInt() : null,
          updateStore: false,
        );
      }
      if (!accepted) {
        _showMessage(data['error'] == 'mic_restricted'
            ? 'استخدام المايك متاح للمالك والمشرفين فقط'
            : response.statusCode == 409
                ? 'هذا المايك مشغول، اختر مايكًا آخر'
                : 'تعذر تغيير المايك، تمت استعادة الحالة السابقة');
      }
    } catch (_) {
      _seatMoveTimers.remove(command.version);
      _seatStateStore.rollbackAfterDisconnect(command.version);
      _showMessage('تعذر الاتصال بالغرفة، تمت استعادة المقعد السابق');
    }
  }

  Future<void> _leaveSeat() async {
    if (_mySeat == null || _isChangingSeat) return;
    setState(() => _isChangingSeat = true);
    try {
      final response = await http.post(
        _seatsUri,
        headers: _headers,
        body: jsonEncode({'seatNumber': null}),
      ).timeout(const Duration(seconds: 8));
      final data = jsonDecode(response.body);
      if (response.statusCode == 200 && data is Map && data['ok'] == true) {
        _applySeatData(Map<String, dynamic>.from(data));
      } else {
        _showMessage('تعذر مغادرة المايك');
        await _refreshSeats();
      }
    } catch (_) {
      _showMessage('تعذر الاتصال بالخادم');
    } finally {
      if (mounted) setState(() => _isChangingSeat = false);
    }
  }

  void _showRoomGiftOverlay(Map<String, dynamic> event) {
    final gift = Map<String, dynamic>.from(event);
    _roomGiftOverlayTimer?.cancel();
    unawaited(_playGiftSound(gift));
    setState(() {
      _activeRoomGift = gift;
      _roomGiftOverlayNonce++;
    });

    // Each gift uses its saved administrator-configured duration.
    // Clamp the value defensively to keep malformed events from sticking.
    final configuredSeconds = double.tryParse((gift['durationSeconds'] ?? '5').toString()) ?? 5.0;
    final durationMilliseconds = (configuredSeconds.clamp(0.1, 60.0) * 1000).round();
    final overlayNonce = _roomGiftOverlayNonce;
    _roomGiftOverlayTimer = Timer(Duration(milliseconds: durationMilliseconds), () {
      _finishRoomGiftOverlay(overlayNonce);
    });
  }

  void _finishRoomGiftOverlay(int nonce) {
    if (!mounted || nonce != _roomGiftOverlayNonce || _activeRoomGift == null) return;
    _roomGiftOverlayTimer?.cancel();
    setState(() => _activeRoomGift = null);
  }

  Future<void> _unlockGiftAudio() async {
    if (_giftAudioUnlocked) return;
    try {
      // Browsers (especially mobile Safari) may suspend audio until a real
      // user gesture. Resume the room player on the first room interaction.
      await _giftAudioPlayer.resume();
      _giftAudioUnlocked = true;
    } catch (error) {
      debugPrint('[GiftSound] audio unlock pending: $error');
    }
  }

  Future<void> _playGiftSound(Map<String, dynamic> gift) async {
    final soundUrl = (gift['soundUrl'] ?? '').toString().trim();
    if (!soundUrl.startsWith('https://')) {
      await _giftAudioPlayer.stop();
      return;
    }
    try {
      await _giftAudioPlayer.stop();
      await _giftAudioPlayer.play(UrlSource(soundUrl));
    } catch (error) {
      debugPrint('[GiftSound] playback failed: $error');
    }
  }

  Widget _roomGiftFullscreenOverlay() {
    final gift = _activeRoomGift!;
    final mediaUrl = (gift['mediaUrl'] ?? '').toString().trim();
    final mediaType = (gift['mediaType'] ?? '').toString().toLowerCase();
    final sender = (gift['senderName'] ?? 'مستخدم').toString();
    final recipient = (gift['recipientName'] ?? 'مستخدم').toString();
    final giftName = (gift['name'] ?? 'هدية').toString();
    Widget animation;
    if (mediaUrl.startsWith('https://') && mediaType == 'svga') {
      animation = SVGAEasyPlayer(
        key: ValueKey('room-gift-svga-$_roomGiftOverlayNonce'),
        resUrl: mediaUrl,
        fit: BoxFit.contain,
        loops: true,
        volume: 0,
        muted: true,
      );
    } else if (mediaUrl.startsWith('https://') &&
        (mediaType == 'gif' || mediaType == 'apng' || mediaUrl.toLowerCase().split('?').first.endsWith('.gif'))) {
      // Use the same animated decoder as the gift picker. Image.network can
      // render an animated GIF as a still frame on some Flutter Web clients.
      animation = GifView.network(
        mediaUrl,
        key: ValueKey('room-gift-gif-$_roomGiftOverlayNonce'),
        width: double.infinity,
        height: double.infinity,
        fit: BoxFit.contain,
        // Loop briefly so the animation remains visible even when the
        // decoder reports a zero/very short duration for optimized GIFs.
        frameRate: 24,
        autoPlay: true,
        loop: true,
        progressBuilder: (context) => Center(
          child: const CircularProgressIndicator(color: _gold),
        ),
        errorBuilder: (context, error, tryAgain) => Center(
          child: Text((gift['iconEmoji'] ?? '🎁').toString(), style: const TextStyle(fontSize: 110)),
        ),
      );
    } else {
      animation = Center(
        child: Text((gift['iconEmoji'] ?? '🎁').toString(), style: const TextStyle(fontSize: 120)),
      );
    }
    return Positioned.fill(
      child: IgnorePointer(
        child: ColoredBox(
          color: HL.c(0x44000000),
          child: Stack(
            fit: StackFit.expand,
            children: [
              Center(child: SizedBox.expand(child: animation)),
              Positioned(
                left: 18,
                right: 18,
                bottom: 34,
                child: Center(
                  child: Container(
                    padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 9),
                    decoration: BoxDecoration(
                      color: HL.c(0xD9000000),
                      borderRadius: BorderRadius.circular(24),
                    ),
                    child: Text(
                      '$sender أهدى $giftName إلى $recipient',
                      maxLines: 2,
                      textAlign: TextAlign.center,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(color: Colors.white, fontSize: 13, fontWeight: FontWeight.w800),
                    ),
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Future<void> _openRoomGiftPicker({
    Map<String, dynamic>? targetRecipient,
    String initialCategory = 'trending',
  }) async {
    if (_roomId.isEmpty || widget.accessToken.isEmpty) {
      _showMessage('تعذر فتح الهدايا: بيانات الغرفة غير مكتملة');
      return;
    }

    try {
      final walletResponse = await http.get(
        Uri.parse('$_apiBase/wallet'),
        headers: _headers,
      ).timeout(const Duration(seconds: 8));
      final walletData = walletResponse.statusCode == 200
          ? jsonDecode(walletResponse.body)
          : null;
      if (walletResponse.statusCode != 200 ||
          walletData is! Map ||
          walletData['balance'] is! num) {
        _showMessage('تعذر تحميل رصيد المحفظة');
        return;
      }
      final walletBalance = (walletData['balance'] as num).toInt();

      final participants = <String, Map<String, dynamic>>{};
      if (targetRecipient != null) {
        final targetId = (targetRecipient['userId'] ?? targetRecipient['id'] ?? '').toString().trim();
        if (targetId.isNotEmpty) {
          participants[targetId] = <String, dynamic>{
            ...targetRecipient,
            'userId': targetId,
            'name': (targetRecipient['name'] ?? targetRecipient['displayName'] ?? 'مستخدم').toString(),
            'avatarUrl': (targetRecipient['avatarUrl'] ?? targetRecipient['avatar'] ?? '').toString(),
          };
        }
      }
      for (final user in [..._seats, ..._audienceUsers]) {
        final id = (user['userId'] ?? user['id'] ?? '').toString().trim();
        if (id.isEmpty) continue;
        participants[id] = <String, dynamic>{
          ...user,
          'userId': id,
          'name': (user['name'] ?? user['displayName'] ?? 'مستخدم').toString(),
          'avatarUrl': (user['avatarUrl'] ?? user['avatar'] ?? '').toString(),
        };
      }
      // Keep the signed-in user selectable too: the API rejects self-gifting
      // with the dedicated "cannot_gift_self" response shown in the sheet.
      final currentUserId = _seatStateStore.currentUserId.trim();
      if (currentUserId.isNotEmpty) {
        final selfSeats = _seats.where((user) => user['isMe'] == true).toList();
        final selfSeat = selfSeats.isEmpty ? null : selfSeats.first;
        participants.putIfAbsent(currentUserId, () => <String, dynamic>{
          'userId': currentUserId,
          'name': (selfSeat?['name'] ?? (_ownerId == currentUserId ? _ownerName : 'أنا')).toString(),
          'avatarUrl': (selfSeat?['avatarUrl'] ?? _seatStateStore.currentAvatarUrl).toString(),
          'isMe': true,
        });
      }
      final recipients = participants.values.toList()
        ..sort((a, b) => (a['name'] ?? '').toString().compareTo((b['name'] ?? '').toString()));

      await showRoomGiftSheet(
        context,
        balance: walletBalance,
        avatarUrl: _seatStateStore.currentAvatarUrl,
        recipients: recipients,
        initialRecipientId: (targetRecipient?['userId'] ?? targetRecipient?['id'] ?? '').toString(),
        initialTab: initialCategory,
        loadGifts: (category) async {
          // Gifts 1.3.11: الأكثر استخدامًا/حقيبتي من gifts/v2،
          // وفئات الكتالوج كما كانت.
          if (category == 'most_used' || category == 'bag') {
            final r = await http.get(
              Uri.parse('$_apiBase/gifts/v2?type=$category'),
              headers: _headers,
            ).timeout(const Duration(seconds: 12));
            final d = jsonDecode(r.body);
            final list = d is Map ? d['gifts'] ?? d['data'] : null;
            if (list is! List) throw Exception('تعذر تحميل الهدايا');
            return list
                .whereType<Map>()
                .map((item) => Map<String, dynamic>.from(item))
                .toList();
          }
          final uri = Uri.parse('$_apiBase/gifts/catalog').replace(
            queryParameters: {'tab': category},
          );
          final response = await http.get(
            uri,
            headers: category == 'country'
                ? _headers
                : const {'Accept': 'application/json'},
          ).timeout(const Duration(seconds: 12));
          final data = jsonDecode(response.body);
          if (response.statusCode != 200 || data is! Map || data['gifts'] is! List) {
            final error = data is Map ? (data['message'] ?? data['error'])?.toString() : null;
            throw Exception(error == null || error.isEmpty
                ? 'تعذر تحميل هدايا هذا التصنيف'
                : error);
          }
          return (data['gifts'] as List)
              .whereType<Map>()
              .map((item) => Map<String, dynamic>.from(item))
              .toList();
        },
        onSend: (gift, quantity, recipientId) async {
          // هدية الحقيبة تُخصم من user_gifts لا من الكوينز (gifts/v2/send).
          if (gift['bag'] == true) {
            final r = await http.post(
              Uri.parse('$_apiBase/gifts/v2/send'),
              headers: _headers,
              body: jsonEncode({
                'place': 'room',
                'place_id': _roomId,
                'id': gift['id'],
                'toUid': recipientId,
                'num': quantity,
                'from_bag': true,
                'idempotencyKey':
                    'roombag:${DateTime.now().microsecondsSinceEpoch}:${gift['id']}:$recipientId',
              }),
            ).timeout(const Duration(seconds: 12));
            final d = jsonDecode(r.body);
            if (d is! Map || d['ok'] != true) {
              throw Exception(
                  (d is Map ? d['message'] ?? d['error'] : null)?.toString() ??
                      'تعذر إرسال هدية الحقيبة');
            }
            final data = d['data'];
            return data is Map
                ? (data['balance'] as num?)?.toInt() ?? walletBalance
                : walletBalance;
          }
          final idempotencyKey =
              'roomgift:${DateTime.now().microsecondsSinceEpoch}:${gift['id']}:$recipientId';
          final response = await http.post(
            Uri.parse('$_apiBase/rooms/${Uri.encodeComponent(_roomId)}/gifts/send'),
            headers: _headers,
            body: jsonEncode({
              'recipientUserId': recipientId,
              'giftId': gift['id'],
              'quantity': quantity,
              'idempotencyKey': idempotencyKey,
            }),
          ).timeout(const Duration(seconds: 12));
          final result = jsonDecode(response.body);
          if ((response.statusCode != 200 && response.statusCode != 201) ||
              result is! Map ||
              result['ok'] != true) {
            final error = result is Map ? result['error']?.toString() : null;
            throw Exception(switch (error) {
              'insufficient_balance' => 'رصيدك من العملات غير كافٍ',
              'recipient_not_present' || 'recipient_not_in_room' || 'recipient_not_room_member' => 'لا يمكن إرسال الهدية لهذا الحساب من هذه الغرفة',
              'cannot_gift_self' => 'لا يمكنك إرسال هدية لنفسك',
              'gift_not_available' => 'هذه الهدية غير متاحة حاليًا',
              'room_not_found' => 'الغرفة لم تعد نشطة',
              _ => 'تعذر إرسال الهدية، حاول مرة أخرى',
            });
          }
          final refreshedWallet = await http.get(
            Uri.parse('$_apiBase/wallet'),
            headers: _headers,
          ).timeout(const Duration(seconds: 8));
          final refreshedData = jsonDecode(refreshedWallet.body);
          if (refreshedWallet.statusCode != 200 ||
              refreshedData is! Map ||
              refreshedData['balance'] is! num) {
            throw Exception('تم الإرسال، لكن تعذر تحديث الرصيد');
          }
          await _refreshSeats();
          return (refreshedData['balance'] as num).toInt();
        },
        onRequestCustomGift: (name, description, bytes, fileName, mediaType, durationMs, soundBytes, soundFileName) async {
          final authResponse = await http.get(
            Uri.parse('$_apiBase/imagekit/auth'),
            headers: _headers,
          ).timeout(const Duration(seconds: 10));
          final authData = jsonDecode(authResponse.body);
          if (authResponse.statusCode != 200 || authData is! Map ||
              authData['token'] == null || authData['signature'] == null ||
              authData['expire'] == null || authData['publicKey'] == null) {
            throw Exception('تعذر تجهيز الرفع إلى ImageKit');
          }

          final uploadRequest = http.MultipartRequest(
            'POST',
            Uri.parse('https://upload.imagekit.io/api/v1/files/upload'),
          );
          uploadRequest.fields.addAll({
            'fileName': fileName,
            'publicKey': authData['publicKey'].toString(),
            'token': authData['token'].toString(),
            'expire': authData['expire'].toString(),
            'signature': authData['signature'].toString(),
            'folder': '/happy-live/custom-gifts',
            'useUniqueFileName': 'true',
          });
          uploadRequest.files.add(http.MultipartFile.fromBytes(
            'file',
            bytes,
            filename: fileName,
          ));
          final uploadStream = await uploadRequest.send().timeout(const Duration(seconds: 60));
          final uploadResponse = await http.Response.fromStream(uploadStream);
          final uploadData = jsonDecode(uploadResponse.body);
          if (uploadResponse.statusCode != 200 || uploadData is! Map ||
              uploadData['url'] == null || uploadData['fileId'] == null) {
            throw Exception('فشل رفع الملف إلى ImageKit');
          }

          String? soundUrl;
          String? soundFileId;
          if (soundBytes != null && soundFileName != null) {
            if (!soundFileName.toLowerCase().endsWith('.mp3') || soundBytes.isEmpty || soundBytes.length > 5 * 1024 * 1024) {
              throw Exception('اختر ملف MP3 لا يتجاوز 5 ميجابايت');
            }

            // ImageKit upload tokens are single-use. Request a fresh signature for
            // the second file instead of reusing the token consumed by the animation.
            final soundAuthResponse = await http.get(
              Uri.parse('$_apiBase/imagekit/auth'),
              headers: _headers,
            ).timeout(const Duration(seconds: 10));
            final soundAuthData = jsonDecode(soundAuthResponse.body);
            if (soundAuthResponse.statusCode != 200 || soundAuthData is! Map ||
                soundAuthData['token'] == null || soundAuthData['signature'] == null ||
                soundAuthData['expire'] == null || soundAuthData['publicKey'] == null) {
              throw Exception('تعذر تجهيز اعتماد مستقل لصوت الهدية (' + soundAuthResponse.statusCode.toString() + ')');
            }

            final soundRequest = http.MultipartRequest(
              'POST',
              Uri.parse('https://upload.imagekit.io/api/v1/files/upload'),
            );
            soundRequest.fields.addAll({
              'fileName': soundFileName,
              'publicKey': soundAuthData['publicKey'].toString(),
              'token': soundAuthData['token'].toString(),
              'expire': soundAuthData['expire'].toString(),
              'signature': soundAuthData['signature'].toString(),
              'folder': '/happy-live/custom-gift-sounds',
              'useUniqueFileName': 'true',
            });
            soundRequest.files.add(http.MultipartFile.fromBytes('file', soundBytes, filename: soundFileName));
            final soundStream = await soundRequest.send().timeout(const Duration(seconds: 60));
            final soundResponse = await http.Response.fromStream(soundStream);
            final soundData = jsonDecode(soundResponse.body);
            if (soundResponse.statusCode != 200 || soundData is! Map ||
                soundData['url'] == null || soundData['fileId'] == null) {
              final providerMessage = soundData is Map
                  ? (soundData['message'] ?? soundData['help'] ?? soundData['error'] ?? 'رد غير معروف من ImageKit')
                  : 'استجابة غير صالحة من ImageKit';
              throw Exception('فشل رفع صوت الهدية إلى ImageKit (' + soundResponse.statusCode.toString() + '): ' + providerMessage.toString());
            }
            soundUrl = soundData['url'].toString();
            soundFileId = soundData['fileId'].toString();
          }

          final response = await http.post(
            Uri.parse('$_apiBase/gifts/custom-requests'),
            headers: _headers,
            body: jsonEncode({
              'requestedName': name,
              'description': description,
              'mediaUrl': uploadData['url'],
              'mediaFileId': uploadData['fileId'],
              'mediaType': mediaType,
              'mediaDurationMs': durationMs,
              'soundUrl': soundUrl,
              'soundFileId': soundFileId,
            }),
          ).timeout(const Duration(seconds: 12));
          final data = jsonDecode(response.body);
          if (response.statusCode != 201 || data is! Map || data['ok'] != true) {
            final error = data is Map ? data['message'] ?? data['error'] : null;
            throw Exception(error?.toString() ?? 'تعذر إرسال اقتراح الهدية');
          }
        },
        onOpenBag: () {
          Navigator.of(context).push(
            MaterialPageRoute<void>(
              builder: (_) => MallPage(accessToken: widget.accessToken),
            ),
          );
        },
        onRecharge: () {
          Navigator.of(context).push(
            MaterialPageRoute(
              builder: (_) => WalletPage(
                apiBase: _apiBase,
                accessToken: widget.accessToken,
              ),
            ),
          );
        },
      );
    } catch (error) {
      _showMessage('تعذر فتح نافذة الهدايا: ${error.toString().replaceFirst('Exception: ', '')}');
    }
  }

  void _showMessage(String message) {
    if (!mounted) return;
    showCenteredNotification(context, 
      SnackBar(content: Text(message), behavior: SnackBarBehavior.floating),
    );
  }

  Future<void> _openCannonBannerRoom(String targetRoomId) async {
    final id = targetRoomId.trim();
    if (id.isEmpty || id == _roomId || widget.accessToken.trim().isEmpty) return;
    try {
      final response = await http.get(
        Uri.parse('$_apiBase/rooms/${Uri.encodeComponent(id)}/seats'),
        headers: _headers,
      ).timeout(const Duration(seconds: 12));
      final payload = jsonDecode(response.body);
      if (response.statusCode != 200 || payload is! Map || payload['room'] is! Map) {
        _showMessage('تعذر فتح الغرفة المطلوبة من بنر المدفع');
        return;
      }
      final targetRoom = Map<String, dynamic>.from(payload['room'] as Map);
      targetRoom['id'] ??= id;
      if (!mounted) return;
      await Navigator.of(context).push(MaterialPageRoute<void>(
        builder: (_) => RoomPage(room: targetRoom, accessToken: widget.accessToken),
      ));
    } catch (_) {
      if (mounted) _showMessage('تعذر الاتصال بالغرفة المطلوبة');
    }
  }

  void _applyRoomCoverUpdate(String url) {
    final next = url.trim();
    if (next.isEmpty || !mounted) return;
    setState(() => _roomCoverUrl = next);
  }

  @override
  Widget build(BuildContext context) {
    if (_isMinimized) {
      return Scaffold(
        backgroundColor: Colors.black,
        body: SizedBox.expand(),
      );
    }
    return Listener(
        onPointerDown: (_) => unawaited(_unlockGiftAudio()),
        child: Stack(
      fit: StackFit.expand,
      children: [
        ChangeNotifierProvider<SeatStateStore>.value(
          value: _seatStateStore,
          child: VoiceRoomDesignPreview(
      room: {
        ...widget.room,
        'imageUrl': _roomCoverUrl,
        'coverUrl': _roomCoverUrl,
        'ownerId': _ownerId,
        'owner': {
          'id': _ownerId,
          'name': _ownerName,
          'avatarUrl': _ownerAvatarUrl,
          'countryName': _ownerCountryName,
        },
        'level': _roomLevel, 'experienceLevel': _roomExperienceLevel,
        'experienceExp': _roomExperienceExp,
        'experienceNextLevelExp': _roomExperienceNextLevelExp,
        'dailyExperienceExp': _roomDailyExperienceExp,
        'micCount': _micCount,
        'micLayoutId': _micLayoutId,
        'description': _roomDescription,
        'giftPrice': _roomGiftPrice,
        'palaceStatus': _roomLevel >= 5 ? 'مفعّل' : 'غير مفعّل',
      },
      chatMessagesPanel: _roomMessagesPanel(),
      chatController: _messageController,
      chatFocusNode: _roomChatFocusNode,
      onSendChat: _sendRoomMessage,
      accessToken: widget.accessToken,
      currentUserCode: _seatStateStore.currentUserCode,
      seats: _seats,
      speakerLevels: _speakerLevels,
      onTapSeat: (seatNumber) {
        if (_pkVisualMode && seatNumber > 12) {
          _selectPkOverflowQueueSeat(seatNumber);
        } else {
          _selectSeat(seatNumber);
        }
      },
      onJoinSeat: (seatNumber) {
        if (_pkVisualMode && seatNumber > 12) {
          _selectPkOverflowQueueSeat(seatNumber);
        } else {
          unawaited(_selectSeat(seatNumber));
        }
      },
      isChangingSeat: _isChangingSeat,
      pendingSeatNumbers: _pendingSeatNumbers,
      audienceCount: _audienceCount,
      audienceUsers: _audienceUsers,
      ownerName: _ownerName,
      ownerAvatarUrl: _ownerAvatarUrl,
      ownerCountryName: _ownerCountryName,
      isCurrentUserRoomOwner: _isRoomOwner,
      canModerateUsers: _isRoomOwner || _amRoomModerator,
      selfMicMuted: _selfMicMuted,
      onToggleSelfMic: _toggleSelfMic,
      speakerMuted: _speakerMuted,
      onToggleSpeaker: () {
        setState(() => _speakerMuted = !_speakerMuted);
        unawaited(AgoraRoomBridge.setSpeakerMuted(_speakerMuted));
      },
      isOnSeat: _mySeat != null,
      onModerateUser: _moderateRoomUser,
      onModerateSeat: _moderateRoomSeat,
      showRoomActions: _showRoomActions,
      onRoomActions: () => setState(() => _showRoomActions = !_showRoomActions),
      onRoomTools: _openRoomTools,
      onOpenEmoji: () => showRoomEmojiSheet(
        context,
        apiBase: _apiBase,
        accessToken: widget.accessToken,
        isOnSeat: _mySeat != null,
        onSend: (data) {
          EmojieController.showingEmojie(
              _seatStateStore.currentUserId, data);
          _seatSocket?.send({
            'type': EmojieController.showEmojie,
            'id_user': _seatStateStore.currentUserId,
            'id': data.id,
            'emoji': data.emoji,
            't_length': data.tLength,
            'emoji_type': data.type,
          });
        },
      ),
      onMinimizeRoom: _minimizeRoom,
      onCloseRoom: _closeRoom,
      onPkReset: () => unawaited(_submitRoomBattleAction('reset')),
      onPkStart: (_isRoomOwner || _amRoomModerator)
          ? () => _startRoomBattle()
          : null,
      onPkOpen: (_isRoomOwner || _amRoomModerator)
          ? () => _openRoomBattleTools(context)
          : null,
      onUpgradeRoom: upgradeRoom,
      onOpenGifts: _openRoomGiftPicker,
      onSendUserGift: (target) => _openRoomGiftPicker(targetRecipient: target),
      onInviteToSeat: _inviteUserToSeat,
      onPickChatImage: _pickAndSendRoomImage,
      onOpenGames: () => _openRoomGames(context),
      onPlayInteraction: _playRoomInteraction,
      onOpenCannonRoom: _openCannonBannerRoom,
      onRoomSettingsChanged: _refreshSeats,
      onRoomCoverChanged: _applyRoomCoverUpdate,
      isRoomDataReady: _roomDataReady,
      roomGiftScores: _roomGiftScores,
      isRoomGiftCounterActive: _roomCounter != null,
      pkTeamMode: _roomBattleTeamMode,
      pkActive: _roomBattleActive,
      pkVisualMode: _pkVisualMode,
      pkStarted: _pkStarted,
      pkBlueScore: _pkBlueScore,
      pkRedScore: _pkRedScore,
      pkUserScores: _pkUserScores,
      pkTimerLabel: _pkTimerLabel,
      pkStartingCountdown: _pkStartingCountdown,
      pkStartHiding: _pkStartHiding,
      pkStartHideDurationSeconds: _pkStartHideDurationSeconds,
      pkStartAnimation: _buildPkStartAnimation(),
      pkEnabled: _pkEnabled,
      pkChallengeTitle: _pkChallengeTitle,
      pkShowChallengeTitle: _pkShowChallengeTitle,
      pkShowStartText: _pkShowStartText,
      pkShowTimer: _pkShowTimer,
      pkSquareRadius: _pkSquareRadius,
      pkSquareWidthPercent: _pkSquareWidthPercent,
      pkSquareHeight: _pkSquareHeight,
      pkSquareAnimation: _buildPkSquareAnimation(),
      pkMediaOpacity: _pkMediaOpacity,
      normalMicBorderColor: _normalMicBorderColor,
      normalMicBorderWidth: _normalMicBorderWidth,
      normalMicFillColor: _normalMicFillColor,
      normalMicFillOpacity: _normalMicFillOpacity,
      pkMicBorderColor: _pkMicBorderColor,
      pkMicBorderWidth: _pkMicBorderWidth,
      pkMicFillColor: _pkMicFillColor,
      pkMicFillOpacity: _pkMicFillOpacity,
      pkBlueMicBorderColor: _pkBlueMicBorderColor,
      pkRedMicBorderColor: _pkRedMicBorderColor,
      micStyleUrl: _micStyleSvgaUrl,
      micChairStyleUrl: _micChairSvgaUrl,
      micLockStyleUrl: _micLockSvgaUrl,
      micCircleScale: _micCircleScale,
      micChairScale: _micChairScale,
      micLockScale: _micLockScale,
      micCircleClarity: _micCircleClarity,
      micChairClarity: _micChairClarity,
      micLockClarity: _micLockClarity,
      micCircleOpacity: _micCircleOpacity,
      micChairOpacity: _micChairOpacity,
      micLockOpacity: _micLockOpacity,
          ),
        ),        MusicFloatingPlayer(controller: _musicController),
        if (_roomCounter != null) _roomCounterBanner(),
        if (_activeRoomGift != null) _roomGiftFullscreenOverlay(),
        ],
        ),
    );
  }

  /// Minimizing the room, as TGParty does it: the room folds into
  /// a floating mini-window over the app and stays connected —
  /// seats, chat and voice keep running. The window drags, snaps
  /// to the nearest side, a tap restores the room and the × leaves
  /// it. (The pack's kit draws the window; this is its web shape:
  /// the room cover, its name and ID, no frame of ours.)
  static const double _miniWidth = 96;
  static const double _miniHeight = 128;
  bool _miniSnapping = false;

  void _minimizeRoom() {
    if (_isMinimized) return;
    final size = MediaQuery.sizeOf(context);
    final padding = MediaQuery.paddingOf(context);
    setState(() {
      _showRoomActions = false;
      _isMinimized = true;
      _miniSnapping = false;
      _miniOffset = Offset(
        size.width - _miniWidth - 12,
        size.height - _miniHeight - padding.bottom - 96,
      );
    });
    _miniOverlayEntry = OverlayEntry(
      builder: (overlayContext) => Positioned.fill(
        child: LayoutBuilder(
          builder: (context, constraints) {
            final padding = MediaQuery.of(overlayContext).padding;
            final maxLeft =
                (constraints.maxWidth - _miniWidth).clamp(0.0, constraints.maxWidth).toDouble();
            final minTop = padding.top;
            final maxTop = (constraints.maxHeight - _miniHeight - padding.bottom)
                .clamp(minTop, constraints.maxHeight)
                .toDouble();
            final left = _miniOffset.dx.clamp(0.0, maxLeft).toDouble();
            final top = _miniOffset.dy.clamp(minTop, maxTop).toDouble();
            return Stack(children: [
              AnimatedPositioned(
                duration: _miniSnapping
                    ? const Duration(milliseconds: 200)
                    : Duration.zero,
                curve: Curves.easeOut,
                left: left,
                top: top,
                child: GestureDetector(
                  onPanStart: (_) => _miniSnapping = false,
                  onPanUpdate: (details) {
                    _miniOffset = Offset(
                      (_miniOffset.dx + details.delta.dx)
                          .clamp(0.0, maxLeft)
                          .toDouble(),
                      (_miniOffset.dy + details.delta.dy)
                          .clamp(minTop, maxTop)
                          .toDouble(),
                    );
                    _miniOverlayEntry?.markNeedsBuild();
                  },
                  onPanEnd: (_) {
                    _miniSnapping = true;
                    _miniOffset = Offset(
                      _miniOffset.dx < maxLeft / 2
                          ? 12.0.clamp(0.0, maxLeft).toDouble()
                          : (maxLeft - 12).clamp(0.0, maxLeft).toDouble(),
                      _miniOffset.dy.clamp(minTop, maxTop).toDouble(),
                    );
                    _miniOverlayEntry?.markNeedsBuild();
                  },
                  child: _miniRoomWindow(),
                ),
              ),
            ]);
          },
        ),
      ),
    );
    Overlay.of(context, rootOverlay: true).insert(_miniOverlayEntry!);
  }

  void _restoreRoom() {
    _miniOverlayEntry?.remove();
    _miniOverlayEntry = null;
    if (mounted) {
      final navigator = Navigator.of(context);
      final route = _roomRoute;
      if (route != null && route.isActive) {
        navigator.popUntil((candidate) => identical(candidate, route));
      }
      setState(() => _isMinimized = false);
    }
  }

  Widget _miniRoomWindow() {
    final cover = _roomCoverUrl.startsWith('https://')
        ? _roomCoverUrl
        : _imageUrl;
    return Material(
      color: Colors.transparent,
      child: GestureDetector(
        onTap: _restoreRoom,
        child: Container(
          width: _miniWidth,
          height: _miniHeight,
          decoration: BoxDecoration(
            color: _sheet,
            borderRadius: BorderRadius.circular(14),
            boxShadow: const [
              BoxShadow(
                color: Color(0x73000000),
                blurRadius: 16,
                offset: Offset(0, 6),
              ),
            ],
            image: cover == null
                ? null
                : DecorationImage(
                    image: NetworkImage(cover),
                    fit: BoxFit.cover,
                  ),
          ),
          child: Stack(children: [
            Positioned(
              left: 0,
              right: 0,
              bottom: 0,
              child: Container(
                padding: const EdgeInsets.fromLTRB(8, 14, 8, 7),
                decoration: const BoxDecoration(
                  gradient: LinearGradient(
                    begin: Alignment.topCenter,
                    end: Alignment.bottomCenter,
                    colors: [Colors.transparent, Color(0xA6000000)],
                  ),
                  borderRadius:
                      BorderRadius.vertical(bottom: Radius.circular(14)),
                ),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      _roomName,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(
                        color: Colors.white,
                        fontSize: 12,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                    if (_roomCode.isNotEmpty)
                      Text(
                        'ID: $_roomCode',
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: TextStyle(
                          color: Colors.white.withValues(alpha: 0.7),
                          fontSize: 9,
                        ),
                      ),
                  ],
                ),
              ),
            ),
            Positioned(
              top: 6,
              left: 6,
              child: GestureDetector(
                onTap: _closeRoom,
                behavior: HitTestBehavior.opaque,
                child: Container(
                  width: 22,
                  height: 22,
                  decoration: BoxDecoration(
                    color: Colors.black.withValues(alpha: 0.35),
                    shape: BoxShape.circle,
                  ),
                  child: const Icon(Icons.close_rounded,
                      color: Colors.white, size: 14),
                ),
              ),
            ),
          ]),
        ),
      ),
    );
  }

  Future<void> _closeRoom() async {
    if (_isClosingRoom) return;
    _miniOverlayEntry?.remove();
    _miniOverlayEntry = null;
    setState(() { _isClosingRoom = true; _showRoomActions = false; });
    try {
      if (_mySeat != null) await _leaveSeat();
      if (mounted) {
        final route = _roomRoute;
        final navigator = Navigator.of(context);
        if (route != null && route.isActive) {
          navigator.removeRoute(route);
        } else {
          navigator.maybePop();
        }
      }
    } finally {
      if (mounted) setState(() => _isClosingRoom = false);
    }
  }

}

/// The identity a chat message carries from the server: sender
/// (wealth) and receiver (charm) levels with their plate pictures,
/// and the worn bubble picture. Absent fields stay empty/0 and are
/// not drawn — nothing is invented for a sender without them.
class _RoomMessageIdentity {
  const _RoomMessageIdentity({
    this.wealthLevel = 0,
    this.wealthBadgeUrl = '',
    this.charmLevel = 0,
    this.charmBadgeUrl = '',
    this.bubbleUrl = '',
  });

  final int wealthLevel;
  final String wealthBadgeUrl;
  final int charmLevel;
  final String charmBadgeUrl;
  final String bubbleUrl;

  factory _RoomMessageIdentity.fromJson(Map<String, dynamic> item) {
    int level(dynamic value) =>
        value is num ? value.toInt() : (int.tryParse('$value') ?? 0);
    String text(List<String> keys) {
      for (final key in keys) {
        final value = item[key]?.toString().trim() ?? '';
        if (value.isNotEmpty && value != 'null') return value;
      }
      return '';
    }

    return _RoomMessageIdentity(
      wealthLevel: level(item['wealthLevel'] ?? item['wealth_level']),
      wealthBadgeUrl:
          text(['wealthBadgeUrl', 'wealth_badge_url', 'senderImage']),
      charmLevel: level(item['charmLevel'] ?? item['charm_level']),
      charmBadgeUrl:
          text(['charmBadgeUrl', 'charm_badge_url', 'receiverImage']),
      bubbleUrl: text(['bubbleUrl', 'bubble_url', 'bu']),
    );
  }
}
