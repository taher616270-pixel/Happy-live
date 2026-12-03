import 'package:general/src/features/live/live_strings.dart';
import 'package:flutter/cupertino.dart';
import 'package:share_plus/share_plus.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/services/dynamic_link_handler.dart';
import 'package:general/src/features/live/engine/models/stream_model.dart';

/// The link a room/live is shared with outside the app. It is the `room_` form
/// (`room_` + base64url(JSON room id)), which `DynamicLinkHandler` opens
/// directly and which every app version in the field understands. It used to
/// be an unprefixed `path: room` envelope that no handler claimed, so the app
/// opened from WhatsApp and then did nothing (#252).
Future<String> liveShareLink(String roomId) =>
    DynamicLinkHandler.instance
        .buildShareLink('room_${DynamicLinkHandler.encodePayload(roomId)}');

Future<void> shareLiveLink(
  BuildContext context,
  StreamModel room,
) async {
  try {
    final String dynamicLink = await liveShareLink(room.streamId.toString());

    await SharePlus.instance.share(
      ShareParams(
        uri: Uri.parse(dynamicLink),
        subject: LiveStrings.amazingRoom.tr(),
      ),
    );
  } catch (error) {
    AppToast.error(context, LiveStrings.unableToShare.tr());
  }
}
