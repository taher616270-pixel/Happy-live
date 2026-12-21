import 'dart:async';

import 'package:flutter/foundation.dart' show visibleForTesting;
import 'package:permission_handler/permission_handler.dart';

import 'log.dart';

/// Asks the user for one runtime permission and returns its status, the way your app asks for every other one.
///
/// Give it to `UTDAudioRoomConfig.requestPermission` (or `controller.seatController.requestPermission`) when your app
/// already routes its permission dialogs through one place: `permission_handler` runs one request at a time, and a
/// second request made while a dialog is up fails with `PlatformException(PermissionHandler.PermissionManager, A request
/// for permissions is already running)`. With it the kit's microphone and Bluetooth requests wait in your app's queue.
///
/// The kit calls it only for a permission whose status is still `denied` (never asked, or asked and refused without
/// "don't ask again"), one permission at a time. If it throws, the kit reads the current status and carries on. It must
/// complete: the seat take waits for it, and the kit's next permission request waits for it at most
/// [utdPermissionQueueSlot] (60 s), then goes ahead.
typedef UTDPermissionRequester = Future<PermissionStatus> Function(Permission permission);

/// One queue for every permission request the kit makes, across all its controllers.
Future<void> _queue = Future<void>.value();

/// The longest one request holds the queue. A request still open after it (a dialog left up, a requester that never
/// completes) keeps its own caller waiting for the real answer, but no longer holds back the requests behind it: they
/// go ahead, and a collision with the open dialog is caught like any other failed request.
@visibleForTesting
Duration utdPermissionQueueSlot = const Duration(seconds: 60);

/// What [utdAskPermissionDetailed] found: the [status] of the permission and whether the user DECIDED it ([decided]: they answered a
/// dialog now, or it was already granted or refused for good). A request that failed (another dialog was running, a platform error, a
/// requester that threw) is not a decision: [decided] is false and [status] is whatever the system says now.
typedef UTDPermissionAnswer = ({PermissionStatus status, bool decided});

/// Asks for [permission] if its status is still `denied`, through [requester] when the app gave one, and returns the
/// status. One request at a time across the whole kit. Never throws: a request that fails (another dialog is running, a
/// platform error, a requester that threw) is logged and answered with the permission's current status, or `denied`
/// when even that cannot be read.
Future<PermissionStatus> utdAskPermission(
  Permission permission, {
  UTDPermissionRequester? requester,
  String tag = '[UTDKit]',
}) async => (await utdAskPermissionDetailed(permission, requester: requester, tag: tag)).status;

/// [utdAskPermission] that also says whether the user decided (see [UTDPermissionAnswer]). The seat take uses it: a microphone the user
/// refused stops the take, a request that merely failed does not.
Future<UTDPermissionAnswer> utdAskPermissionDetailed(
  Permission permission, {
  UTDPermissionRequester? requester,
  String tag = '[UTDKit]',
}) {
  final result = Completer<UTDPermissionAnswer>();
  _queue = _queue.then((_) async {
    final ask = _askOnce(permission, requester, tag);
    unawaited(ask.then(result.complete));
    await ask.timeout(utdPermissionQueueSlot, onTimeout: () {
      utdLog(() => '$tag permission $permission — still open after $utdPermissionQueueSlot, the queue goes on');
      return (status: PermissionStatus.denied, decided: false);
    });
  });
  return result.future;
}

Future<UTDPermissionAnswer> _askOnce(Permission permission, UTDPermissionRequester? requester, String tag) async {
  final PermissionStatus status;
  try {
    status = await permission.status;
  } catch (e) {
    utdLog(() => '$tag permission $permission — status unreadable, not asked: $e');
    return (status: PermissionStatus.denied, decided: false);
  }
  if (!status.isDenied) return (status: status, decided: true);
  utdLog(() => '$tag permission $permission — asking the user (the dialog stays up until they answer)');
  try {
    final answer = await (requester ?? _requestDirectly)(permission);
    utdLog(() => '$tag permission $permission — answered: $answer');
    return (status: answer, decided: true);
  } catch (e) {
    utdLog(() => '$tag permission $permission — request failed, keeping the current status: $e');
    try {
      return (status: await permission.status, decided: false);
    } catch (_) {
      return (status: PermissionStatus.denied, decided: false);
    }
  }
}

Future<PermissionStatus> _requestDirectly(Permission permission) => permission.request();
