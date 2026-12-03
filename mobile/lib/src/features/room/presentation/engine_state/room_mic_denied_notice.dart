import 'package:general/src/core/index.dart';
import 'package:general/src/core/utils/permission_request.dart';
import 'package:general/src/features/room/room_strings.dart';

/// What the room says when the kit (utd_audio_room_kit 4.0.3) did not take the seat because the user refused the microphone (`onError` code
/// `mic_permission_denied`). The kit's own text is only en/ar; the room says it in the user's language. When the refusal is for good (the system
/// no longer asks) a toast is not enough, so the room offers the app settings.
abstract final class RoomMicDeniedNotice {
  const RoomMicDeniedNotice._();

  static const String code = 'mic_permission_denied';

  /// Test seams: the system's answer and the settings page.
  static Future<bool> Function() isPermanentlyDenied = () => Permission.microphone.isPermanentlyDenied;
  static Future<bool> Function() openSettings = openAppSettings;

  /// The kit's `onError(code, message)`: only the microphone refusal is the room's to say; the other codes keep the kit's own handling.
  static Future<void> handle(BuildContext context, String errorCode) async {
    if (errorCode != code) return;
    final forGood = await isPermanentlyDenied();
    if (!context.mounted) return;
    if (!forGood) {
      AppToast.warning(context, RoomStrings.micDeniedSeat.tr());
      return;
    }
    final open = await AppConfirmDialog.show(
      context,
      title: RoomStrings.couldNotTakeSeat.tr(),
      body: RoomStrings.micDeniedSeat.tr(),
      confirmLabel: RoomStrings.openSettings.tr(),
    );
    if (open) await openSettings();
  }
}
