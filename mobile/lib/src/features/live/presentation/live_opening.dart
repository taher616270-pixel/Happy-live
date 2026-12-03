import 'package:flutter/foundation.dart';
import 'package:general/src/components/utd_stream/early_stream_token.dart';
import 'package:general/src/components/utd_stream/join_timeline.dart';
import 'package:general/src/features/live/engine/stream_token_service.dart';

/// What the tapped broadcast card knew: the broadcast screen draws it the moment it opens, until the connection is up.
class LiveOpeningCard {
  const LiveOpeningCard({required this.id, this.title, this.cover, this.ownerName, this.ownerImage});

  final String id;
  final String? title;
  final String? cover;
  final String? ownerName;
  final String? ownerImage;
}

/// The tap on a broadcast card: asks for the stream token now (the screen's token provider takes it) and keeps the card's own
/// data for the screen to show while it connects. No picture is fetched ahead: the card's cover is already the list's.
abstract final class LiveOpening {
  const LiveOpening._();

  static LiveOpeningCard? _card;

  /// [card] keys: `id`, `name`, `cover`, `ownerName`, `ownerImage` (the room card's fields).
  static void start(Map<String, Object?> card) {
    final id = '${card['id']}';
    _card = LiveOpeningCard(
      id: id,
      title: card['name'] as String?,
      cover: card['cover'] as String?,
      ownerName: card['ownerName'] as String?,
      ownerImage: card['ownerImage'] as String?,
    );
    EarlyStreamToken.start(id, () => StreamTokenService.fetchResult(streamId: id));
  }

  /// The card of [id] once; null when the screen was not opened from a card (the host's own start, a link, a restore).
  static LiveOpeningCard? take(String id) {
    final card = _card;
    if (card == null || card.id != id) return null;
    _card = null;
    return card;
  }

  static void resetForTest() => _card = null;
}

/// Whether the card's cover is still up, and the two stages the connection stamps. [opening] starts as [covered] (false when the
/// stream's own controller is reused: coming back from the minimized window must not cover a connected room), goes false when the stream
/// connects or fails to, and stays false.
class LiveOpeningGate {
  LiveOpeningGate({required bool covered, required this.myId}) : opening = ValueNotifier<bool>(covered);

  final ValueNotifier<bool> opening;
  final String myId;

  Listenable? _connection;
  ValueListenable<Set<String>>? _speakers;
  bool Function()? _isConnected;
  bool _disposed = false;

  /// Starts watching a controller: [connection] changes when the link does, [speakers] holds who is heard.
  void watch({required bool Function() isConnected, required Listenable connection, required ValueListenable<Set<String>> speakers}) {
    _unwatch();
    _isConnected = isConnected;
    _connection = connection;
    _speakers = speakers;
    connection.addListener(_onConnection);
    speakers.addListener(_onSpeakers);
    _onConnection();
  }

  /// The connection failed: the cover goes, so the kit's own state is seen.
  void failed() {
    if (!_disposed) opening.value = false;
  }

  void _onConnection() {
    if (_disposed || !(_isConnected?.call() ?? false)) return;
    JoinTimeline.mark('connected');
    opening.value = false;
  }

  // Anyone but me being heard is the first audio of this entry.
  void _onSpeakers() {
    if (_disposed) return;
    if (_speakers!.value.any((id) => id != myId)) JoinTimeline.mark('firstAudio');
  }

  void _unwatch() {
    _connection?.removeListener(_onConnection);
    _speakers?.removeListener(_onSpeakers);
    _connection = null;
    _speakers = null;
  }

  void dispose() {
    _disposed = true;
    _unwatch();
    opening.dispose();
  }
}
