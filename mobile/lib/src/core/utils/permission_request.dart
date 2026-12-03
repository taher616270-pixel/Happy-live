import 'dart:async';

import 'package:general/src/core/utils/methods.dart';
import 'package:permission_handler/permission_handler.dart';

export 'package:permission_handler/permission_handler.dart';

/// Single chain that serializes every permission prompt in the app.
class PermissionRequest {
  PermissionRequest._();

  static Future<void> _permissionChain = Future<void>.value();

  /// Central permission requester — the ONLY way the app may call
  /// `.request()`.
  ///
  /// permission_handler's platform side handles a single in-flight request; a
  /// second concurrent `.request()` throws
  /// `PlatformException(PermissionHandler.PermissionManager, A request for
  /// permissions is already running...)`. Serializing all requests through one
  /// Future chain removes the race, and any residual platform failure is
  /// recorded non-fatal and degraded to the permission's current status
  /// instead of crashing. Never throws.
  static Future<PermissionStatus> ask(Permission permission) {
    final completer = Completer<PermissionStatus>();
    _permissionChain = _permissionChain.then((_) async {
      PermissionStatus result;
      try {
        result = await permission.request();
      } catch (e, s) {
        Methods.recordNonFatal(e, s,
            reason: 'Permission.request($permission) failed — '
                'falling back to current status');
        try {
          result = await permission.status;
        } catch (_) {
          result = PermissionStatus.denied;
        }
      }
      completer.complete(result);
    });
    return completer.future;
  }
}
