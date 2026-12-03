import 'package:general/src/components/utd_stream/early_stream_token.dart';
import 'package:general/src/components/utd_stream/join_timeline.dart';
import 'package:general/src/features/live/engine/stream_token_service.dart';
import 'package:utd_live_room_kit/utd_live_room_kit.dart'
    show UTDTokenDeniedException, UTDTokenException, UTDTokenRequest, UTDTokenResponse;

/// The live kit's token provider. The kit (4.0) holds no app key and mints nothing: every token of a stream comes from our
/// server (`POST live/streams/{id}/token`, which decides the identity and the role and signs the engine mint with the server
/// secret). The kit asks for the first token, for every redial after a drop (`request.rejoin`) and for every renewal; an
/// answer that throws is the join's error.
class LiveTokenAsker {
  LiveTokenAsker({
    required this.streamId,
    required this.onBanned,
    required this.isStreamOpen,
    required this.onToken,
    Future<StreamTokenResult> Function()? fetch,
  }) : _fetch = fetch ?? (() => StreamTokenService.fetchResult(streamId: streamId));

  final String streamId;

  /// Shows the app's ban dialog and takes the user home. Awaited: the route is already popped when the kit resumes.
  final Future<void> Function() onBanned;

  /// False once the stream screen let go of its controller (the user left).
  final bool Function() isStreamOpen;

  /// The engine's answer before it goes to the kit (the bearer renewal starts from it).
  final void Function(Map<String, dynamic> data) onToken;

  final Future<StreamTokenResult> Function() _fetch;

  bool _asked = false;
  bool _banHandled = false;

  /// The kit asked at least once (the token started at the tap was taken or is no longer wanted).
  bool get asked => _asked;

  Future<UTDTokenResponse> call(UTDTokenRequest request) async {
    // A ban answered once is answered for the whole entry: no fetch, no second dialog.
    if (_banHandled) throw const UTDTokenDeniedException('banned', 'banned');
    _asked = true;
    // The mint started at the tap answers the first ask only; a redial takes a fresh token (the early one is spent and its
    // media token may have expired during the drop).
    final early = request.rejoin ? null : EarlyStreamToken.take<StreamTokenResult>(streamId);
    if (early == null) JoinTimeline.mark('tokenReq');
    final result = await (early ?? _fetch());
    if (early == null) JoinTimeline.mark('tokenResp');
    // Banned: the engine refused the mint because of WHO this is, so there is no token coming. The dialog is the app's,
    // shown once; the answer is UTDTokenDeniedException (final: the kit does not ask again, shows no ban dialog and no
    // error screen).
    if (result.isBanned) {
      _banHandled = true;
      await onBanned();
      throw const UTDTokenDeniedException('banned', 'banned');
    }
    // The stream closed while the redial waited: no token for a stream that is gone.
    if (request.rejoin && !isStreamOpen()) throw UTDTokenException('The stream was closed');
    final data = result.data;
    // No token and no ban: our server or the engine failed.
    if (data == null) throw UTDTokenException('The stream token could not be fetched');
    onToken(data);
    return UTDTokenResponse.fromJson(data);
  }
}
