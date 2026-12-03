import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter/widgets.dart' show GlobalKey;
import 'package:general/src/features/room/engine/equality_value_notifier.dart';
import 'package:general/src/features/room/engine/models/enter_room_model.dart';
import 'package:general/src/components/utd_stream/user_in_room_model.dart';
import 'package:general/src/components/utd_stream/join_timeline.dart';

/// The state the audio room and the live broadcast read from the same room:
/// the entered room, who is an admin in it, the viewers' profiles, the
/// caller's coins and the exit/enter hand-off flags. It lives here, below both
/// features, so neither has to import the other to reach it; the audio room's
/// `RoomData` and the live room's `LiveRoomData` keep their own controllers
/// and forward these to the one session.
class RoomSession {
  RoomSession._();

  static final RoomSession instance = RoomSession._();

  /// A fresh, unshared session for tests.
  @visibleForTesting
  RoomSession.forTest();

  // ===== The entered room =====

  // Kept (stale) after exit on purpose: post-exit readers see the last room,
  // while the setter can detect the ENTER-ROOM response (the one carrying
  // `admins`).
  EnterRoomModel? _room;
  EnterRoomModel get room => _room!;

  /// [room] without the throw before the first enter-room response.
  EnterRoomModel? get roomOrNull => _room;

  /// Bumped every time the room record is replaced (the stub of the rooms list, the enter-room response, the reset on exit): what draws the
  /// room's name, id and owner (the header) listens to it, so it never keeps the empty stub it was built with.
  final ValueNotifier<int> roomVersion = ValueNotifier<int>(0);

  set room(EnterRoomModel value) {
    _room = value;
    roomVersion.value++;
    // Only the enter-room response has a non-null admins list; the pre-
    // navigation stub built from the rooms list does not.
    if (value.admins != null) {
      JoinTimeline.mark('enterRoomResp');
      if (_adminsCompleter != null && !_adminsCompleter!.isCompleted) {
        _adminsCompleter!.complete(value.admins!);
      }
    }
  }

  Completer<List<String>>? _adminsCompleter;

  /// Resolves with the room's backend admin list the moment an enter-room
  /// response with a non-null `admins` lands (immediately if it already did).
  Future<List<String>> get adminsWhenLoaded {
    final loaded = _room;
    if (loaded?.admins != null) return Future.value(loaded!.admins!);
    _adminsCompleter ??= Completer<List<String>>();
    return _adminsCompleter!.future;
  }

  // ===== Roles =====

  /// In-room admin membership, keyed by user id. Seeded from the enter-room
  /// admin list and kept in sync by the role-change events of whichever
  /// controller is live. Every UI gate reads this map.
  final Map<String, String> adminsInRoom = {};

  /// The admins the SERVER named, and only they: filled from the enter-room admin list and from the server's (or the owner's) `updateAdmins` frame, never from the
  /// engine's `_role_change` (any member can publish one for himself, and the kit takes it from anyone). The gate of the frames that change what the room shows reads
  /// this list (room_frame_trust.dart); [adminsInRoom] stays what the UI gates read.
  final Set<String> trustedAdmins = <String>{};

  /// Bumped whenever admin/role state changes so role-dependent widgets
  /// rebuild. Only a rebuild signal; the data lives in [adminsInRoom].
  final ValueNotifier<int> roleVersion = ValueNotifier<int>(0);
  void bumpRoleVersion() => roleVersion.value++;

  // ===== Who is here, and what the caller holds =====

  final Map<int, UserInRoomModel> users = {};
  final EqualityValueNotifier<String> myCoins =
      EqualityValueNotifier<String>('');
  final EqualityValueNotifier<bool> minimizeGiftFamous =
      EqualityValueNotifier<bool>(false);
  final EqualityValueNotifier<bool> isRoomLocked =
      EqualityValueNotifier<bool>(false);

  // ===== Room screens on the tree =====

  int _screensMounted = 0;

  /// Whether ANY room screen (audio or live) is on the tree right now. A
  /// connected controller says nothing about what the user can see: it stays
  /// connected while minimized (by design) and also after a failed restore. This
  /// is the only signal that separates the two. Not cleared by [reset]: the
  /// screens deregister themselves when they go.
  bool get anyScreenMounted => _screensMounted > 0;

  /// A room screen registers itself in `initState`...
  void screenMounted() => _screensMounted++;

  /// ...and deregisters in `dispose`.
  void screenUnmounted() {
    if (_screensMounted > 0) _screensMounted--;
  }

  // ===== Where the people sit on screen =====

  /// The key of each seated person's avatar, by user id: the gifts fly from and
  /// to these, the owner header and the live header read them.
  final Map<String, GlobalKey> seatAvatarKeys = {};

  /// The user id on each seat, by seat index (PK scoring reads it).
  final Map<int, String> seatAvatarIds = {};

  // ===== Enter / exit hand-off =====

  Completer<bool>? _exitRoomCompleter;

  /// True while the quit-room call of the room being left is in flight.
  bool get isExitingRoom =>
      _exitRoomCompleter != null && !_exitRoomCompleter!.isCompleted;

  void startExitRoom() {
    _exitRoomCompleter = Completer<bool>();
  }

  void completeExitRoom({bool success = true}) {
    if (_exitRoomCompleter != null && !_exitRoomCompleter!.isCompleted) {
      _exitRoomCompleter!.complete(success);
    }
  }

  /// Waits for the quit-room call in flight; returns at once when there is
  /// none. Gives up after ten seconds and lets the next entry through.
  Future<void> waitForExitRoomComplete() async {
    if (_exitRoomCompleter != null && !_exitRoomCompleter!.isCompleted) {
      await _exitRoomCompleter!.future.timeout(
        const Duration(seconds: 10),
        onTimeout: () {
          _exitRoomCompleter = null;
          return false;
        },
      );
    }
  }

  bool _enterRoomDispatchedAtTap = false;

  /// Set when the enter-room request was sent at tap time, before the route
  /// was pushed, so the response overlaps the transition.
  void markEnterRoomDispatchedAtTap() => _enterRoomDispatchedAtTap = true;

  /// Reads AND clears the tap-dispatch flag.
  bool takeEnterRoomDispatchedAtTap() {
    final value = _enterRoomDispatchedAtTap;
    _enterRoomDispatchedAtTap = false;
    return value;
  }

  /// Back to a session with no room, as on every room exit. The last [room]
  /// stays readable (see above); everything that was per-room is cleared.
  void reset() {
    myCoins.value = '';
    minimizeGiftFamous.value = false;
    isRoomLocked.value = false;
    adminsInRoom.clear();
    trustedAdmins.clear();
    seatAvatarKeys.clear();
    seatAvatarIds.clear();
    roleVersion.value = 0;
    _enterRoomDispatchedAtTap = false;
    // Release pending admin waiters (they resolve to "not an admin") and start
    // the next room with a fresh completer.
    if (_adminsCompleter != null && !_adminsCompleter!.isCompleted) {
      _adminsCompleter!.complete(const []);
    }
    _adminsCompleter = null;
  }
}
