import 'package:flutter/material.dart';

import '../controller/utd_room_controller.dart';
import '../models/minimize_config.dart';
import 'mini_overlay_data.dart';
import 'mini_overlay_machine.dart';

class UTDMinimizeController {
  final UTDRoomController _controller;

  UTDMinimizeController(this._controller);

  UTDMiniOverlayMachine get _machine => UTDMiniOverlayMachine.instance;

  bool get isMinimizing => _machine.isMinimizing;

  ValueNotifier<UTDMiniOverlayState> get stateNotifier =>
      _machine.stateNotifier;

  UTDMinimizeConfig? _config;
  UTDMinimizeConfig? get config => _config;

  void configure(UTDMinimizeConfig config) {
    _config = config;
  }

  UTDMinimizeData? _data;
  UTDMinimizeData? get data => _data;

  NavigatorState? _navigator;

  void captureNavigation(BuildContext context) {
    _navigator = Navigator.of(context);
    final route = ModalRoute.of(context);
    _data = UTDMinimizeData(
      controller: _controller,
      routeName: route?.settings.name,
      routeArguments: route?.settings.arguments,
    );
  }

  bool startMinimize(BuildContext context) {
    if (isMinimizing) return false;
    if (!_controller.isConnected) return false;

    captureNavigation(context);
    _machine.changeState(UTDMiniOverlayState.minimizing);
    Navigator.of(context).pop();
    return true;
  }

  bool restore(BuildContext context) {
    if (!isMinimizing || _data == null) return false;

    // Validate BEFORE touching the state machine.
    //
    // It used to leave the minimized state first and check the route second,
    // which turned a recoverable failure into a permanent one: the state said
    // "back in the room", so the floating window disappeared; the return said
    // "did not restore", so no room opened; and `isMinimizing` was now false,
    // so the window never came back. The connection stayed live underneath —
    // the user was left in a room they could neither see, reach, nor leave,
    // with the audio still playing.
    //
    // A missing route name happens when the navigation was captured from a
    // context that had already been popped. Whether that is the app's mistake
    // or ours, the failure has to be survivable.
    final name = _data!.routeName;
    final args = _data!.routeArguments;
    if (name == null) return false;

    _machine.changeState(UTDMiniOverlayState.inAudioRoom);

    WidgetsBinding.instance.addPostFrameCallback((_) {
      Navigator.of(context).pushNamed(name, arguments: args);
    });
    return true;
  }

  bool restoreWithNavigator() {
    if (!isMinimizing || _data == null || _navigator == null) return false;

    _machine.changeState(UTDMiniOverlayState.inAudioRoom);

    final nav = _navigator!;
    final name = _data!.routeName;
    final args = _data!.routeArguments;
    if (name == null) return false;

    WidgetsBinding.instance.addPostFrameCallback((_) {
      nav.pushNamed(name, arguments: args);
    });
    return true;
  }

  Future<void> close() async {
    await _controller.leave();
    _machine.changeState(UTDMiniOverlayState.idle);
    _config?.onClose?.call();
    _data = null;
    _navigator = null;
  }

  /// Dismiss the overlay without triggering onClose or leaving the room.
  /// Used internally when the package auto-cleans a previous room.
  void dismiss() {
    // The overlay machine is a process-wide singleton: a late dismiss from an
    // old room's leave() must not close the overlay a newer room is showing.
    if (_controller.ownsProcessWideState) {
      _machine.changeState(UTDMiniOverlayState.idle);
    }
    _data = null;
    _navigator = null;
  }
}
