import 'package:general/src/features/chats/common/messages_parameter.dart';
import 'package:general/src/features/chats/domain/shared_room_wire.dart';
import 'package:general/src/features/chats/common/share_wire.dart';
import 'package:general/src/features/chats/chats_routes.dart';
import 'package:general/src/features/chats/data/engine/chat_push_cleaner.dart';
import 'package:general/src/features/chats/chat_strings.dart';
import 'package:general/src/features/chats/domain/group_chat_parameter.dart';
import 'dart:async';
import 'package:general/src/features/chats/data/local/tables/chat_tables.dart' show RoomType;
import 'dart:collection';

import 'package:audioplayers/audioplayers.dart';
import 'package:general/src/core/base/first_info_gate.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/utils/app_lifecycle_signal.dart';

class InAppChatNotifier {
  InAppChatNotifier._internal();

  static final InAppChatNotifier _instance = InAppChatNotifier._internal();

  static InAppChatNotifier get instance => _instance;

  int? _activePeerUserId;

  int? _activeGroupRoomId;

  final LinkedHashMap<int, int> _lastNotifiedByRoom = LinkedHashMap<int, int>();
  static const int _lastNotifiedCap = 256;

  OverlayEntry? _currentEntry;
  Timer? _dismissTimer;

  AudioPlayer? _player;
  static const String _soundAsset = 'lib/src/features/chats/assets/sounds/chat_notification.wav';


  void setActivePeer(int? peerUserId) {
    _activePeerUserId = peerUserId;
    if (peerUserId != null && peerUserId > 0) {
      unawaited(ChatPushCleaner.clearForPeer(peerUserId));
    }
  }

  void setActiveGroup(int? serverRoomId) {
    _activeGroupRoomId = serverRoomId;
  }

  void clearActive() {
    _activePeerUserId = null;
    _activeGroupRoomId = null;
  }

  void clearActivePeerIfMatches(int? peerUserId) {
    if (peerUserId != null && _activePeerUserId == peerUserId) {
      _activePeerUserId = null;
    }
  }

  void clearActiveGroupIfMatches(int? serverRoomId) {
    if (serverRoomId != null && _activeGroupRoomId == serverRoomId) {
      _activeGroupRoomId = null;
    }
  }

  void _recordNotified(int serverRoomId, int identity) {
    _lastNotifiedByRoom.remove(serverRoomId);
    _lastNotifiedByRoom[serverRoomId] = identity;
    while (_lastNotifiedByRoom.length > _lastNotifiedCap) {
      _lastNotifiedByRoom.remove(_lastNotifiedByRoom.keys.first);
    }
  }

  void reset() {
    clearActive();
    _lastNotifiedByRoom.clear();
    _removeBanner();
  }

  int? get activeGroupRoomId => _activeGroupRoomId;

  int? get activePeerUserId => _activePeerUserId;

  void closeActiveGroupIfMatches(int serverRoomId) {
    if (_activeGroupRoomId != serverRoomId) return;
    _activeGroupRoomId = null;
    _removeBanner();
    final navigator = navKey.currentState;
    if (navigator != null && navigator.canPop()) {
      navigator.pop();
    }
  }


  void notifyIncoming({
    required Map<String, dynamic> json,
    required int serverRoomId,
  }) {
    if (!AppLifecycleSignal.isForeground.value) return;
    if (FirstInfoGate.blocking) return;

    final senderId = _asInt(json['user_id'] ?? json['sender_id']);
    final me = MyDataModel.getInstance().id;
    if (senderId == null || me == null || senderId == me) return;

    if ((json['kind']?.toString()) == 'system') return;

    final identity = _asInt(
          json['id'] ?? json['server_message_id'] ?? json['server_seq'],
        ) ??
        0;
    if (identity != 0) {
      final last = _lastNotifiedByRoom[serverRoomId];
      if (last != null && identity <= last) return;
      _recordNotified(serverRoomId, identity);
    }

    if (_activeGroupRoomId != null && _activeGroupRoomId == serverRoomId) return;
    if (_activePeerUserId != null && _activePeerUserId == senderId) return;

    final senderName = _senderName(json);
    final body = previewFor(json);

    final isGroup = _isGroup(json);
    final String title;
    final String avatarUrl;
    final String preview;
    if (isGroup) {
      final groupName = _groupName(json);
      title = groupName.isNotEmpty ? groupName : senderName;
      avatarUrl = _groupImage(json);
      preview = (body.isNotEmpty && senderName.isNotEmpty)
          ? '$senderName: $body'
          : body;
    } else {
      title = senderName;
      avatarUrl = _senderImage(json);
      preview = body;
    }

    _playSound();
    _showBanner(
      title: title,
      preview: preview,
      avatarUrl: avatarUrl,
      peerUserId: senderId,
      hasColorName: _hasColorName(json),
      isGroup: isGroup,
      kind: SharedRoomWire.kindOf(json),
      serverRoomId: serverRoomId,
      groupId: _groupId(json),
    );
  }


  void _playSound() {
    try {
      final player = _player ??= AudioPlayer()..audioCache = AudioCache(prefix: '');
      player.setReleaseMode(ReleaseMode.stop);
      unawaited(_replay(player));
    } catch (_) {
      try {
        SystemSound.play(SystemSoundType.alert);
      } catch (_) {
      }
    }
  }

  Future<void> _replay(AudioPlayer player) async {
    try {
      await player.stop();
      await player.play(AssetSource(_soundAsset), volume: 1.0);
    } catch (_) {
      try {
        SystemSound.play(SystemSoundType.alert);
      } catch (_) {}
    }
  }


  void _showBanner({
    required String title,
    required String preview,
    required String avatarUrl,
    required int peerUserId,
    required bool hasColorName,
    required bool isGroup,
    required RoomType? kind,
    required int serverRoomId,
    required int? groupId,
  }) {
    final overlay = navKey.currentState?.overlay;
    if (overlay == null) return;

    _removeBanner();

    final entry = OverlayEntry(
      builder: (context) => _ChatHeadsUpBanner(
        title: title,
        preview: preview,
        avatarUrl: avatarUrl,
        onTap: () {
          _removeBanner();
          if (FirstInfoGate.defer(() => _openFromBanner(isGroup, kind, serverRoomId, groupId, title, avatarUrl, peerUserId, hasColorName))) return;
          _openFromBanner(isGroup, kind, serverRoomId, groupId, title, avatarUrl, peerUserId, hasColorName);
        },
        onDismiss: _removeBanner,
      ),
    );
    _currentEntry = entry;
    overlay.insert(entry);

    _dismissTimer?.cancel();
    _dismissTimer = Timer(const Duration(seconds: 4), _removeBanner);
  }

  void _openFromBanner(bool isGroup, RoomType? kind, int serverRoomId, int? groupId, String title, String avatarUrl, int peerUserId, bool hasColorName) {
    if (isGroup) {
      _openGroup(chatRoomId: serverRoomId, groupId: groupId, name: title, image: avatarUrl, kind: kind);
    } else {
      _openChat(peerUserId: peerUserId, name: title, image: avatarUrl, hasColorName: hasColorName);
    }
  }

  void _removeBanner() {
    _dismissTimer?.cancel();
    _dismissTimer = null;
    _currentEntry?.remove();
    _currentEntry = null;
  }

  void _openChat({
    required int peerUserId,
    required String name,
    required String image,
    required bool hasColorName,
  }) {
    final navigator = navKey.currentState;
    if (navigator == null) return;
    navigator.pushNamed(
      ChatsRoutes.messages,
      arguments: MessagesParameter(
        userId: peerUserId.toString(),
        name: name,
        image: image,
        hasColorName: hasColorName,
      ),
    );
  }

  void _openGroup({
    required int chatRoomId,
    required int? groupId,
    required String name,
    required String image,
    RoomType? kind,
  }) {
    final navigator = navKey.currentState;
    if (navigator == null) return;
    navigator.pushNamed(
      kind == RoomType.channel
          ? ChatsRoutes.channelChatDetailScreen
          : ChatsRoutes.groupChatDetailScreen,
      arguments: GroupChatParameter(
        groupId: groupId ?? chatRoomId,
        chatRoomId: chatRoomId,
        name: name,
        avatar: image,
      ),
    );
  }


  @visibleForTesting
  static String previewFor(Map<String, dynamic> json) {
    final body = json['message']?.toString();
    final share = ShareWire.previewText(body);
    if (share != null) return share;
    if (body != null && body.trim().isNotEmpty) return body.trim();
    switch (json['type']?.toString()) {
      case 'image':
        return StringManager.photo.tr();
      case 'audio':
        return ChatStrings.voice.tr();
      case 'video':
        return ChatStrings.video.tr();
      default:
        return '';
    }
  }

  String _senderName(Map<String, dynamic> json) {
    final user = json['user'];
    if (user is Map) {
      final name = (user['name'] ?? user['user_name'])
          ?.toString();
      if (name != null && name.trim().isNotEmpty) return name.trim();
    }
    final flat =
        (json['user_name'] ?? json['name'])?.toString();
    if (flat != null && flat.trim().isNotEmpty) return flat.trim();
    return ChatStrings.message.tr();
  }

  String _senderImage(Map<String, dynamic> json) {
    final user = json['user'];
    if (user is Map) {
      final image = (user['image'] ?? user['user_image'] ?? user['userImage'])
          ?.toString();
      if (image != null && image.isNotEmpty) return image;
    }
    final flat =
        (json['user_image'] ?? json['userImage'] ?? json['image'])?.toString();
    return flat ?? '';
  }

  bool _hasColorName(Map<String, dynamic> json) {
    final user = json['user'];
    final raw = (user is Map)
        ? (user['has_color_name'] ?? user['hasColorName'])
        : (json['has_color_name'] ?? json['hasColorName']);
    if (raw is bool) return raw;
    return raw?.toString() == 'true' || raw?.toString() == '1';
  }

  bool _isGroup(Map<String, dynamic> json) => SharedRoomWire.kindOf(json) != null;

  String _groupName(Map<String, dynamic> json) {
    final group = SharedRoomWire.blockOf(json, SharedRoomWire.kindOf(json));
    if (group != null) {
      final name = (group['name'] ?? group['title'])?.toString();
      if (name != null && name.trim().isNotEmpty) return name.trim();
    }
    return '';
  }

  String _groupImage(Map<String, dynamic> json) {
    final group = SharedRoomWire.blockOf(json, SharedRoomWire.kindOf(json));
    if (group != null) {
      final image = (group['image'] ?? group['avatar'])?.toString();
      if (image != null && image.isNotEmpty) return image;
    }
    return '';
  }

  int? _groupId(Map<String, dynamic> json) {
    final group = SharedRoomWire.blockOf(json, SharedRoomWire.kindOf(json));
    return group == null ? null : _asInt(group['id']);
  }

  static int? _asInt(dynamic v) {
    if (v == null) return null;
    if (v is int) return v;
    if (v is num) return v.toInt();
    return int.tryParse(v.toString());
  }

  void dispose() {
    _removeBanner();
    _lastNotifiedByRoom.clear();
    _player?.dispose();
    _player = null;
  }
}

class _ChatHeadsUpBanner extends StatelessWidget {
  const _ChatHeadsUpBanner({
    required this.title,
    required this.preview,
    required this.avatarUrl,
    required this.onTap,
    required this.onDismiss,
  });

  final String title;
  final String preview;
  final String avatarUrl;
  final VoidCallback onTap;
  final VoidCallback onDismiss;

  @override
  Widget build(BuildContext context) {
    return Positioned(
      top: MediaQuery.paddingOf(context).top + 8.h,
      left: 12.w,
      right: 12.w,
      child: Material(
        color: ColorManager.transparent,
        child: Dismissible(
          key: const ValueKey('in_app_chat_banner'),
          direction: DismissDirection.up,
          onDismissed: (_) => onDismiss(),
          child: GestureDetector(
            onTap: onTap,
            child: Container(
              padding: context.paddingSymmetric(vertical: AppSpace.sm, horizontal: AppSpace.md),
              decoration: BoxDecoration(
                color: AppRole.surface,
                borderRadius: AppRadius.lg.radius,
                boxShadow: [
                  BoxShadow(
                    color: AppRole.textPrimary.withValues(alpha: 0.18),
                    blurRadius: 12,
                    offset: const Offset(0, 4),
                  ),
                ],
              ),
              child: Row(
                children: [
                  UserImage(
                    image: avatarUrl,
                    displayName: title,
                    imageSize: 44,
                    borderRadius: AppRadius.sheet.radius,
                  ),
                  AppSpace.sm.wBox,
                  Expanded(
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        TextWidget(
                          title,
                          isTranslate: false,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: context.bodyMedium.w600
                              .colorExt(AppRole.textPrimary),
                        ),
                        if (preview.isNotEmpty) ...[
                          AppSpace.xs.hBox,
                          TextWidget(
                            preview,
                            isTranslate: false,
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: context.bodyMedium
                                .colorExt(AppRole.textSecondary),
                          ),
                        ],
                      ],
                    ),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}
