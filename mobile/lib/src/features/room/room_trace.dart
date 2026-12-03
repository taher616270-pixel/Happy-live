import 'package:flutter/foundation.dart';

/// A short line that stays in release logs (debugPrint reaches logcat in every mode): only what the tap, the exit and the stage pushes did, never
/// user data. [tag] is `ROOM_EXIT`, `ROOM_NAV` or `ROOM_CONN` (connection state changes).
void roomTrace(String tag, String message) => debugPrint('[$tag] $message');
