import 'package:flutter/material.dart';
import 'room_tools_api.dart';
import 'room_tools_models.dart';

typedef ToolCb = void Function(BuildContext context);
typedef RoomMicToggle = Future<bool> Function(bool open);

/// The three switches of TGParty's effects sheet (room_effect_dailog.dart):
/// block gift effects, entries, banners. A switch is on when the thing
/// shows. [onToggle] receives the key ('gifts' | 'entries' | 'banners')
/// and the new value, and answers whether it stuck.
class RoomEffectsActions {
  final bool showGifts;
  final bool showEntries;
  final bool showBanners;
  final Future<bool> Function(String key, bool value) onToggle;

  const RoomEffectsActions({
    required this.showGifts,
    required this.showEntries,
    required this.showBanners,
    required this.onToggle,
  });
}

/// Everything the basic-tools sheet can open. A null callback hides its
/// tile: the sheet never shows a tool that does nothing.
class RoomToolsActions {
  // TGParty tools, in sheet order after the speaker and the room lock.
  final ToolCb? background;
  final ToolCb? seatShape;
  final ToolCb? micMode;
  final RoomEffectsActions? effects;
  final ToolCb? clearChat;
  final ToolCb? moderators;
  final ToolCb? bannedUsers;

  // Real tools this app already has, after the TGParty ones.
  final ToolCb? counter, pk, salute, games, music, soundEffect;
  final ToolCb? settings, activity;

  /// Speaker (remote audio) on/off; the tile shows only when wired.
  final Future<bool> Function(bool soundOn)? onSpeakerToggle;

  /// Lock/unlock the comments; owner or admin, label flips live.
  final Future<bool> Function(bool locked)? onCommentsLockToggle;

  final RoomMicToggle? onMicToggle;
  final Future<bool> Function(bool enabled)? onChatTabsToggle;
  final VoidCallback? onOpenGifts;

  // Disguised stand-ins (gift categories named visual effect / red
  // envelope / lucky draw, wallet named store): their tiles are gone.
  // The fields stay only until room_page stops passing them.
  @Deprecated('tile removed; stop wiring this')
  final ToolCb? redEnvelope, lucky, visualEffect, store;

  const RoomToolsActions({
    this.background,
    this.seatShape,
    this.micMode,
    this.effects,
    this.clearChat,
    this.moderators,
    this.bannedUsers,
    this.counter,
    this.pk,
    this.salute,
    this.games,
    this.music,
    this.soundEffect,
    this.settings,
    this.activity,
    this.onSpeakerToggle,
    this.onCommentsLockToggle,
    this.onMicToggle,
    this.onChatTabsToggle,
    this.onOpenGifts,
    this.redEnvelope,
    this.lucky,
    this.visualEffect,
    this.store,
  });
}

class RoomToolsController extends ChangeNotifier {
  RoomToolsController({
    required this.roomId,
    required this.role,
    this.actions = const RoomToolsActions(),
    this.micOpen = true,
    this.speakerOn = true,
    this.commentsLocked = false,
    this.chatTabsEnabled = false,
  }) {
    _load();
  }

  final String roomId;
  final RoomRole role;
  final RoomToolsActions actions;

  bool locked = false;
  bool micOpen;
  bool speakerOn;
  bool commentsLocked;
  bool chatTabsEnabled;
  bool chatTabsBusy = false;
  bool loadingLock = true;
  bool lockReady = false;
  bool lockBusy = false;
  bool micBusy = false;
  bool speakerBusy = false;
  bool commentsBusy = false;
  bool _disposed = false;

  @override
  void dispose() {
    _disposed = true;
    super.dispose();
  }

  Future<void> _load() async {
    final state = await RoomToolsApi.fetchLocked(roomId);
    if (_disposed) return;
    if (state != null) {
      locked = state;
      lockReady = true;
    }
    loadingLock = false;
    notifyListeners();
  }

  Future<void> refreshLock() async {
    if (loadingLock || lockBusy) return;
    loadingLock = true;
    notifyListeners();
    final state = await RoomToolsApi.fetchLocked(roomId);
    if (_disposed) return;
    if (state != null) {
      locked = state;
      lockReady = true;
    }
    loadingLock = false;
    notifyListeners();
  }

  Future<bool> toggleLock({String? password}) async {
    if (lockBusy || !lockReady || !role.isOwner) return false;
    lockBusy = true;
    notifyListeners();
    final next = !locked;
    var ok = false;
    try {
      ok = await RoomToolsApi.setLocked(roomId, next, password: password);
    } catch (_) {
      ok = false;
    }
    if (_disposed) return false;
    if (ok) locked = next;
    lockBusy = false;
    notifyListeners();
    return ok;
  }

  Future<bool> toggleSpeaker() async {
    final callback = actions.onSpeakerToggle;
    if (speakerBusy || callback == null) return false;
    speakerBusy = true;
    notifyListeners();
    final next = !speakerOn;
    var ok = false;
    try {
      ok = await callback(next);
    } catch (_) {
      ok = false;
    }
    if (_disposed) return false;
    if (ok) speakerOn = next;
    speakerBusy = false;
    notifyListeners();
    return ok;
  }

  Future<bool> toggleCommentsLock() async {
    final callback = actions.onCommentsLockToggle;
    if (commentsBusy || callback == null || !role.canManage) return false;
    commentsBusy = true;
    notifyListeners();
    final next = !commentsLocked;
    var ok = false;
    try {
      ok = await callback(next);
    } catch (_) {
      ok = false;
    }
    if (_disposed) return false;
    if (ok) commentsLocked = next;
    commentsBusy = false;
    notifyListeners();
    return ok;
  }

  Future<bool> toggleChatTabs() async {
    if (chatTabsBusy || !role.canManage) return false;
    chatTabsBusy = true;
    notifyListeners();
    final next = !chatTabsEnabled;
    var ok = false;
    try {
      final callback = actions.onChatTabsToggle;
      if (callback != null) ok = await callback(next);
    } catch (_) {
      ok = false;
    }
    if (_disposed) return false;
    if (ok) chatTabsEnabled = next;
    chatTabsBusy = false;
    notifyListeners();
    return ok;
  }

  Future<bool> toggleMic() async {
    if (micBusy) return false;
    micBusy = true;
    notifyListeners();
    final next = !micOpen;
    var ok = true;
    try {
      final callback = actions.onMicToggle;
      if (callback != null) ok = await callback(next);
    } catch (_) {
      ok = false;
    }
    if (_disposed) return false;
    if (ok) micOpen = next;
    micBusy = false;
    notifyListeners();
    return ok;
  }
}
