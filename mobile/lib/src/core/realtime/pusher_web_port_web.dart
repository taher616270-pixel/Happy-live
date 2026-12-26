import 'dart:async';
import 'dart:convert';
import 'dart:js_interop';

import 'package:general/src/core/realtime/pusher_encrypted.dart';
import 'package:general/src/core/realtime/pusher_transport.dart';
import 'package:pusher_channels_flutter/pusher_channels_flutter.dart';
import 'package:web/web.dart' as web;

/// Pusher Channels over the browser WebSocket (protocol v7), behind the
/// same [PusherPort] the native plugin serves. It mirrors what the plugin
/// reports: CONNECTED/DISCONNECTED states, `pusher:subscription_succeeded`
/// as an event, presence members as callbacks, user (watchlist) events,
/// client events, user sign-in, and decryption of `private-encrypted-`
/// channels with the authorizer's shared secret.
///
/// Reconnection is the transport's job (it re-opens on DISCONNECTED), the
/// same contract as native: this port never retries by itself.
class WebPusherPort implements PusherPort {
  String _apiKey = '';
  String _cluster = '';
  void Function(String current, String previous)? _onConnectionState;
  void Function(String message, int? code, dynamic error)? _onError;
  void Function(PusherEvent event)? _onEvent;
  void Function(String message, dynamic error)? _onSubscriptionError;
  Future<dynamic> Function(String channel, String socketId)? _onAuthorizer;
  Future<dynamic> Function(String socketId)? _onUserAuthentication;
  void Function(String event, dynamic data)? _onUserEvent;
  void Function(String channel, String id, dynamic info)? _onMemberAdded;
  void Function(String channel, String id, dynamic info)? _onMemberRemoved;

  web.WebSocket? _socket;
  String? _socketId;
  String _state = 'DISCONNECTED';
  bool _wantConnected = false;
  Timer? _pingTimer;
  int _activityTimeoutSeconds = 120;

  /// Channels asked for, whether the socket is up yet or not. Re-subscribed
  /// on every (re)connection, like the native library does.
  final Set<String> _channels = {};

  /// shared_secret per private-encrypted- channel, from its authorizer.
  final Map<String, String> _sharedSecrets = {};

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
  }) async {
    // A rekey (the panel's Key/Cluster changed) hands init() new keys while a
    // socket is up: drop the old connection so connect() opens with the new
    // ones, the same contract the native plugin's init has.
    if (_socket != null && (apiKey != _apiKey || cluster != _cluster)) {
      _pingTimer?.cancel();
      final socket = _socket;
      _socket = null;
      _socketId = null;
      socket?.close();
      _setState('DISCONNECTED');
    }
    _apiKey = apiKey;
    _cluster = cluster;
    _onConnectionState = onConnectionState;
    _onError = onError;
    _onEvent = onEvent;
    _onSubscriptionError = onSubscriptionError;
    _onAuthorizer = onAuthorizer;
    _onUserAuthentication = onUserAuthentication;
    _onUserEvent = onUserEvent;
    _onMemberAdded = onMemberAdded;
    _onMemberRemoved = onMemberRemoved;
  }

  void _setState(String next) {
    if (_state == next) return;
    final previous = _state;
    _state = next;
    _onConnectionState?.call(next, previous);
  }

  @override
  Future<void> connect() async {
    _wantConnected = true;
    if (_socket != null) return;
    final host = _cluster.isEmpty
        ? 'ws.pusherapp.com'
        : 'ws-$_cluster.pusher.com';
    final url = 'wss://$host/app/$_apiKey'
        '?protocol=7&client=flutter-web&version=1.0.0&flash=false';
    final socket = web.WebSocket(url);
    _socket = socket;
    _setState('CONNECTING');
    socket.addEventListener(
      'message',
      (web.MessageEvent event) {
        final data = event.data;
        if (data is JSString) _onMessage(data.toDart);
      }.toJS,
    );
    socket.addEventListener(
      'close',
      (web.CloseEvent event) {
        if (!identical(_socket, socket)) return;
        _socket = null;
        _socketId = null;
        _pingTimer?.cancel();
        _setState('DISCONNECTED');
      }.toJS,
    );
    socket.addEventListener(
      'error',
      (web.Event event) {
        _onError?.call('websocket error', null, null);
      }.toJS,
    );
  }

  @override
  Future<void> disconnect() async {
    _wantConnected = false;
    _pingTimer?.cancel();
    final socket = _socket;
    _socket = null;
    _socketId = null;
    socket?.close();
    _setState('DISCONNECTED');
  }

  void _send(Map<String, dynamic> message) {
    final socket = _socket;
    if (socket == null || socket.readyState != web.WebSocket.OPEN) return;
    socket.send(jsonEncode(message).toJS);
  }

  void _armPing() {
    _pingTimer?.cancel();
    // Pusher expects a ping when the connection has been idle for the
    // activity timeout it announced; half of it is safely inside.
    final seconds = (_activityTimeoutSeconds ~/ 2).clamp(10, 120);
    _pingTimer = Timer.periodic(Duration(seconds: seconds), (_) {
      _send({'event': 'pusher:ping', 'data': {}});
    });
  }

  void _onMessage(String raw) {
    dynamic decoded;
    try {
      decoded = jsonDecode(raw);
    } catch (_) {
      return;
    }
    if (decoded is! Map) return;
    final event = decoded['event']?.toString() ?? '';
    final channel = decoded['channel']?.toString() ?? '';
    dynamic data = decoded['data'];
    if (data is String) {
      try {
        data = jsonDecode(data);
      } catch (_) {
        // Keep the raw string; the transport decodes again defensively.
      }
    }

    switch (event) {
      case 'pusher:connection_established':
        _socketId = (data as Map?)?['socket_id']?.toString();
        final timeout = (data as Map?)?['activity_timeout'];
        if (timeout is num) _activityTimeoutSeconds = timeout.toInt();
        _armPing();
        _setState('CONNECTED');
        for (final name in List.of(_channels)) {
          unawaited(_subscribeNow(name));
        }
        return;
      case 'pusher:ping':
        _send({'event': 'pusher:pong', 'data': {}});
        return;
      case 'pusher:pong':
        return;
      case 'pusher:error':
        final body = data is Map ? data : const {};
        _onError?.call(
          body['message']?.toString() ?? 'pusher error',
          (body['code'] as num?)?.toInt(),
          null,
        );
        return;
      case 'pusher_internal:subscription_succeeded':
        _onEvent?.call(PusherEvent(
          channelName: channel,
          eventName: 'pusher:subscription_succeeded',
          data: data is String ? data : jsonEncode(data),
        ));
        return;
      case 'pusher_internal:member_added':
        final body = data is Map ? data : const {};
        _onMemberAdded?.call(
          channel,
          body['user_id']?.toString() ?? '',
          body['user_info'],
        );
        return;
      case 'pusher_internal:member_removed':
        final body = data is Map ? data : const {};
        _onMemberRemoved?.call(
          channel,
          body['user_id']?.toString() ?? '',
          null,
        );
        return;
      case 'pusher_internal:subscription_error':
      case 'pusher:subscription_error':
        _onSubscriptionError?.call('subscription failed for $channel', data);
        return;
      case 'pusher:signin_success':
        return;
    }

    if (channel.isEmpty) {
      // User-authentication events (the watchlist) arrive channel-less.
      _onUserEvent?.call(event, data);
      return;
    }

    dynamic payload = data;
    if (channel.startsWith('private-encrypted-')) {
      final secret = _sharedSecrets[channel];
      final plain =
          secret == null ? null : decryptPusherEncrypted(secret, data);
      if (plain == null) {
        _onSubscriptionError?.call(
          'could not decrypt an event on $channel',
          null,
        );
        return;
      }
      payload = plain;
    }
    _onEvent?.call(PusherEvent(
      channelName: channel,
      eventName: event,
      data: payload is String ? payload : jsonEncode(payload),
      userId: decoded['user_id']?.toString(),
    ));
  }

  @override
  Future<void> subscribe(String channel) async {
    _channels.add(channel);
    if (_socketId != null) await _subscribeNow(channel);
  }

  Future<void> _subscribeNow(String channel) async {
    final socketId = _socketId;
    if (socketId == null || !_wantConnected) return;
    final needsAuth = channel.startsWith('private-') ||
        channel.startsWith('presence-');
    if (!needsAuth) {
      _send({
        'event': 'pusher:subscribe',
        'data': {'channel': channel},
      });
      return;
    }
    try {
      final answer = await _onAuthorizer?.call(channel, socketId);
      if (_socketId != socketId) return; // reconnected meanwhile
      final body = answer is Map ? answer : const {};
      final secret = body['shared_secret'];
      if (secret is String && secret.isNotEmpty) {
        _sharedSecrets[channel] = secret;
      }
      _send({
        'event': 'pusher:subscribe',
        'data': {
          'channel': channel,
          if (body['auth'] != null) 'auth': body['auth'],
          if (body['channel_data'] != null)
            'channel_data': body['channel_data'],
        },
      });
    } catch (e) {
      // The transport already recorded/refused this in its authorizer; the
      // channel stays in _channels and its join watch drives the retry.
      _onSubscriptionError?.call('authorization failed for $channel', e);
    }
  }

  @override
  Future<void> unsubscribe(String channel) async {
    _channels.remove(channel);
    _sharedSecrets.remove(channel);
    _send({
      'event': 'pusher:unsubscribe',
      'data': {'channel': channel},
    });
  }

  @override
  Future<void> signIn() async {
    final socketId = _socketId;
    if (socketId == null) throw StateError('no socket id to sign in with');
    final answer = await _onUserAuthentication?.call(socketId);
    final body = answer is Map ? answer : const {};
    _send({
      'event': 'pusher:signin',
      'data': {
        if (body['auth'] != null) 'auth': body['auth'],
        if (body['user_data'] != null) 'user_data': body['user_data'],
      },
    });
  }

  @override
  Future<void> trigger(String channel, String event, String data) async {
    _send({'event': event, 'channel': channel, 'data': data});
  }

  @override
  Future<String?> socketId() async => _socketId;
}
