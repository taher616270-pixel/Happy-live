import 'dart:async';

import 'package:flutter/foundation.dart';

/// Where the room's audio engine connection is. The room is on screen whatever it says: entering the room (the app's own request) is done
/// before the engine is asked for anything, so a failed connect is a state the room shows, not a room that is missing.
enum RoomEngineStatus { connecting, connected, failed }

class RoomEngineState extends ChangeNotifier {
  RoomEngineState({this.connectTimeout = const Duration(seconds: 20)});

  /// A connect that neither succeeds nor fails in this time is a failed one: the user is not left looking at a skeleton for ever.
  final Duration connectTimeout;

  RoomEngineStatus _status = RoomEngineStatus.connecting;
  bool _bodyShown = false;
  int _attempt = 0;
  Timer? _timer;

  RoomEngineStatus get status => _status;

  /// How many times the engine was asked again (the room is rebuilt with a new key each time; entering the room is not repeated).
  int get attempt => _attempt;

  /// True once the kit's own room body (its seats with the people on them) is up: until then the room draws its own layer from the card's data.
  bool get bodyShown => _bodyShown;

  /// The kit's body is on screen (the token answered and the seats were primed), or the room was already connected when the screen came back.
  void bodyReady() {
    if (_bodyShown) return;
    _bodyShown = true;
    notifyListeners();
  }

  /// Starts waiting for a connect: a timer turns it into a failed one when nothing happens.
  void startConnecting() {
    _set(RoomEngineStatus.connecting);
    _timer?.cancel();
    _timer = Timer(connectTimeout, () {
      if (_status == RoomEngineStatus.connecting) _set(RoomEngineStatus.failed);
    });
  }

  void connected() {
    _timer?.cancel();
    _set(RoomEngineStatus.connected);
  }

  void failed() {
    _timer?.cancel();
    _set(RoomEngineStatus.failed);
  }

  /// The user asked to try again: only the engine connection starts over (the room widget gets a new key from [attempt]).
  void retry() {
    _attempt++;
    _bodyShown = false;
    startConnecting();
  }

  void _set(RoomEngineStatus next) {
    if (_status == next) return;
    _status = next;
    notifyListeners();
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }
}
