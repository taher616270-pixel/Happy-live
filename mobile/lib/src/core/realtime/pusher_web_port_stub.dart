import 'package:general/src/core/realtime/pusher_transport.dart';
import 'package:pusher_channels_flutter/pusher_channels_flutter.dart';

/// Non-web placeholder: never constructed (the plugin port serves native).
class WebPusherPort implements PusherPort {
  Never _unsupported() =>
      throw UnsupportedError('WebPusherPort is web-only');

  @override
  Future<void> init({
    required String apiKey,
    required String cluster,
    required void Function(String current, String previous) onConnectionState,
    required void Function(String message, int? code, dynamic error) onError,
    required void Function(PusherEvent event) onEvent,
    required void Function(String message, dynamic error) onSubscriptionError,
    required Future<dynamic> Function(String channel, String socketId)
        onAuthorizer,
    required Future<dynamic> Function(String socketId) onUserAuthentication,
    required void Function(String event, dynamic data) onUserEvent,
    required void Function(String channel, String id, dynamic info)
        onMemberAdded,
    required void Function(String channel, String id, dynamic info)
        onMemberRemoved,
  }) =>
      _unsupported();

  @override
  Future<void> connect() => _unsupported();

  @override
  Future<void> disconnect() => _unsupported();

  @override
  Future<void> subscribe(String channel) => _unsupported();

  @override
  Future<void> unsubscribe(String channel) => _unsupported();

  @override
  Future<void> signIn() => _unsupported();

  @override
  Future<void> trigger(String channel, String event, String data) =>
      _unsupported();

  @override
  Future<String?> socketId() => _unsupported();
}
