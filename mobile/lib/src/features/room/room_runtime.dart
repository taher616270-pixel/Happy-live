import 'package:flutter/widgets.dart';

/// What `core` needs from the room feature, without naming it.
///
/// `RoomStateManager` owns the app-wide room state (which room, audio or live,
/// minimized or not, the entry/exit lock) and `AppGoApp` owns the root layout;
/// both used to reach straight into `features/room` for the parts only the room
/// knows: its session objects (`RoomData`, `LiveRoomData`), the two kits'
/// minimize controllers, its cleanup sequence, its password prompt and its
/// app-wide overlay layer. Those parts live behind this contract now.
///
/// `RoomModule.registerDependencies` installs the implementation at startup,
/// in the same synchronous pass that registers the rest of the container and
/// before `runApp`, so every caller below runs after it. It is a static slot
/// rather than a GetIt registration on purpose: `DependencyInjectionService
/// .reset()` clears the container across an `await` on logout / account
/// switch, and the root layout rebuilds through that window.
abstract class RoomRuntime {
  /// Null only in a build without the room feature.
  static RoomRuntime? instance;

  /// Throws when no room feature was installed — a room cannot be entered or
  /// left in such a build, so there is no behaviour to fall back to.
  static RoomRuntime get installed =>
      instance ??
      (throw StateError(
        'RoomRuntime is not installed: RoomModule has not '
        'registered its dependencies',
      ));

  /// The room's app-wide layer around every route: the banner strip and the
  /// floating mini-window a minimized audio or live room leaves behind.
  Widget buildAppShell(Widget? child);

  /// Whether ANY room screen (audio or live) is on the tree right now.
  bool get anyRoomScreenMounted;

  /// Id and owner id of the room record the room feature currently holds.
  String get currentRoomId;
  String get currentRoomOwnerId;

  /// The password prompt shown before entering a locked room.
  Widget buildPasswordPrompt({required String roomId, required bool isLive});

  /// Seeds the room record from the cached copy of [room], or from [room].
  void prepareRoomData(Object room);

  /// Fires `enter_room` at tap time so the network round-trip overlaps the
  /// route transition; the room screen then skips its own dispatch.
  void dispatchEnterRoomAtTap(BuildContext context, Object room);

  /// Restores the audio room's mini-window. False when it is not minimized.
  bool restoreMinimizedAudioRoom();

  /// Restores the live room's mini-window. False when it is not minimized.
  bool restoreMinimizedLiveRoom();

  /// Takes the signed-in user off the mic seat in the UI, if they are on one.
  /// Never throws.
  Future<void> leaveMySeat();

  /// Waits for an exit already in flight to finish.
  Future<void> waitForExitRoomComplete();

  /// Closes the exit in flight, if any. Idempotent.
  void completeExitRoom({bool success = true});

  /// Leaves the room [oldRoomId] on the way into another one: dismisses its
  /// mini-window, runs the room cleanup, leaves the audio session and tears the
  /// live controller down.
  Future<void> tearDownForSwitch(int oldRoomId);

  /// Leaves the room [roomId] for good: room cleanup, audio, the live
  /// controller, then closes the exit.
  ///
  /// [isCurrent] is asked between the steps: false means this exit was given up on (its time ran out, or the next room has been entered), so the
  /// steps still to come would act on the NEXT room (its controller, its data) and are not run.
  Future<void> tearDownForExit(int roomId, {bool Function()? isCurrent});

  /// A user's exit that did not finish in time: lets go of the room [roomId] without waiting for it. Leaves the seat and ends the audio session
  /// of the room's own controller in the background (never awaited, never throws), resets the room's data. Only acts on the room it is asked for.
  void abandonExit(int roomId);

  /// Set by the room feature: takes the viewer into the room a banner came
  /// from. Static (not a member) so implementations of this contract need no
  /// change.
  static Future<void> Function(Map<String, dynamic> banner)? stripOpener;

  /// Takes the viewer into the room a banner came from ([banner] is the
  /// banner's payload: `room_id`, `room_owner_id`, `room_type`, …): restores it
  /// when it is the minimized current room, otherwise asks and enters. A build
  /// without rooms does nothing.
  static Future<void> openFromStrip(Map<String, dynamic> banner) async =>
      stripOpener?.call(banner);

  /// Set by the room feature: whether an exit from the room is in flight.
  /// Static for the same reason as [stripOpener].
  static bool Function()? exitingProbe;

  /// True while the room is being left; false in a build without rooms.
  static bool get isExitingRoom => exitingProbe?.call() ?? false;
}
