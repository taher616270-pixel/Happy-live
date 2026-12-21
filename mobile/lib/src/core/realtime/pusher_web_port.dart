/// The browser implementation of [PusherPort] (see pusher_transport.dart).
///
/// The vendored pusher_channels_flutter fork is android/ios only, so on web
/// the same port is served by a small Pusher-protocol (v7) client over the
/// browser WebSocket. Native keeps the plugin exactly as before.
library;

export 'pusher_web_port_stub.dart'
    if (dart.library.js_interop) 'pusher_web_port_web.dart';
