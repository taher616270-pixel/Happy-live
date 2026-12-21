part of '../utd_room_controller.dart';

/// What the parts of [UTDRoomController] read from the controller itself (its collaborators and shared state). The controller
/// provides every member; this only lets the part files, which are mixins of the same class, name them.
mixin _UTDSurface {
  UTDRoomManager get _roomManager;
  UTDKitApis get _apis;
  UTDQualityTelemetry get _quality;
  UTDRoster get _roster;
  UTDSessionWiring get _wiring;
  UTDMicTracker get _mic;
  UTDHostActions get _host;
  UTDMutedMicPreparer get _mutedMic;
  UTDChatBanList get _chatBans;
  UTDSeatController get seatController;
  UTDMediaController get mediaController;
  UTDChatController get chatController;
  UTDMinimizeController get minimize;
  UTDPipController get pip;
  UTDMusicController get music;
  UTDRoomManager get roomManager;
  UTDTokenProvider get tokenProvider;
  ValueNotifier<bool> get chatBanned;
  ValueNotifier<bool> get chatMuted;
  void noteTokenChatMuted(bool muted, String? roomName);
  void resetChatMute(String? roomName);
  ValueNotifier<bool> get commentsLocked;
  bool get isConnected;
  bool get leaveSeatOnAppKill;
  String? get localIdentity;

  /// The room name and join options of the last [connect], so a re-established
  /// session lands in the same room with the same setup.
  _UTDJoinRequest? _lastJoin;
  bool _disposed = false;
  bool _attrsRefusalReported = false;

  /// Guards against firing [onBanned] more than once (e.g. the `_banned`
  /// message and the participant-removed disconnect that follows it).
  bool _banHandled = false;

  /// True while remote video is disabled because the app is backgrounded.
  bool _videoPausedForBackground = false;

  UTDTokenRefresher? get _tokenRefresher;
  set _tokenRefresher(UTDTokenRefresher? v);
  VoidCallback? get _modeIdSyncListener;
  set _modeIdSyncListener(VoidCallback? v);
  String? get _joinedRoomName;
  set _joinedRoomName(String? v);

  void _applyRoomScopedReset(String? joiningRoom);
  void _ensureModeIdSync();
  void _syncRejoinProvider();
  void _leaveSeatBestEffort();
  void _armLeave();
  void _clearLeave();
  void _registerLifecycleWatcher();
  void _unregisterLifecycleWatcher();
  void _noteAttributeWriteFailure(Object e);
  bool _isRenewalWorthRetrying(Object error);
  Future<String?> _renewUserToken();
  Future<UTDTokenResponse> _mintFreshToken({bool rejoin = false});
  void adoptTokenResponse(UTDTokenResponse res);
  Future<void> handleIncomingInvitation(Map<String, dynamic> data);
}
