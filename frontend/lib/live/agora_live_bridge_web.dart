import 'dart:js_interop';

@JS('window.happyLiveLive.join')
external JSPromise<JSAny?> _join(JSString appId, JSString channel,
    JSString token, JSNumber uid, JSBoolean publish);
@JS('window.happyLiveLive.leave')
external JSPromise<JSAny?> _leave();
@JS('window.happyLiveLive.flipCamera')
external JSPromise<JSAny?> _flip();
@JS('window.happyLiveLive.setMuted')
external JSPromise<JSAny?> _setMuted(JSBoolean muted);

class AgoraLiveBridge {
  static Future<void> join(
      {required String appId,
      required String channel,
      required String token,
      required int uid,
      required bool publish}) async {
    await _join(appId.toJS, channel.toJS, token.toJS, uid.toDouble().toJS,
            publish.toJS)
        .toDart;
  }

  static Future<void> leave() async {
    try {
      await _leave().toDart;
    } catch (_) {}
  }

  static Future<void> flipCamera() async {
    try {
      await _flip().toDart;
    } catch (_) {}
  }

  static Future<void> setMuted(bool muted) async {
    try {
      await _setMuted(muted.toJS).toDart;
    } catch (_) {}
  }
}
