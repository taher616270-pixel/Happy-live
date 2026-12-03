import 'package:drift/drift.dart';
import 'package:flutter/foundation.dart';

import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/ui/app_svg_icon.dart' show AppSvg;
import 'package:general/src/core/base/slot_registry.dart';

/// What a message body is. Stored in the drift `messages.type` and
/// `rooms.last_preview_type` columns as the type's [id] (a plain integer), so
/// every row written by an older build reads back unchanged.
///
/// The chat knows four types by name ([text], [image], [audio], [video]). Any
/// other kind of message (a CP request card, ...) is a type its own feature
/// puts it in the `chat.message_renderers` place with the [id] it was always stored under.
/// A stored id nobody registers (the feature is not in this build) still reads
/// back, keeps its id when the row is written again, and is drawn as an empty
/// text bubble.
@immutable
final class MessageContentType {
  const MessageContentType._(this.id);

  final int id;

  static const MessageContentType text = MessageContentType._(0);
  static const MessageContentType image = MessageContentType._(1);
  static const MessageContentType audio = MessageContentType._(2);
  static const MessageContentType video = MessageContentType._(3);

  /// A message whose `type` no feature of this build knows (the feature that owns it is not installed): never drawn from its body, always the
  /// neutral «unsupported message» bubble. Stored as -1.
  static const MessageContentType unsupported = MessageContentType._(-1);

  static const List<MessageContentType> builtIn = [text, image, audio, video];

  /// The type stored as [id]: a built-in one, or an id only a feature knows.
  static MessageContentType fromId(int id) {
    for (final t in builtIn) {
      if (t.id == id) return t;
    }
    return MessageContentType._(id);
  }

  /// Same value as [id] (the old enum's `.index`).
  int get index => id;

  /// How a feature-owned type is sent, listed and previewed; null for a
  /// built-in type or one no feature in this build registered.
  MessageContentTypeEntry? get entry {
    for (final e in _featureContentTypes()) {
      if (e.dbId == id) return e;
    }
    return null;
  }

  /// The wire name the server stores (`type` of a sent message).
  String get sendWire {
    if (this == image) return 'image';
    if (this == audio) return 'audio';
    if (this == video) return 'video';
    return entry?.sendWire ?? 'text';
  }

  /// The `type` string the message widgets and the list card switch on.
  String get listWire {
    if (this == image) return 'img';
    if (this == audio) return 'voice';
    if (this == video) return 'video';
    if (this == unsupported) return 'unsupported';
    return entry?.listWire ?? 'text';
  }

  /// The one-glyph preview of a message with no readable body in the list.
  String get previewGlyph {
    if (this == image) return '📷';
    if (this == audio) return '🎙️';
    if (this == video) return '🎬';
    return entry?.previewGlyph ?? '';
  }

  /// What a list row says for a feature-owned type it names by its list `type` string: the glyph, then the words the feature gave it (when it gave any).
  static String previewLineOfListWire(String wire) {
    for (final e in _featureContentTypes()) {
      if (e.listWire != wire) continue;
      final words = e.previewLabel?.call() ?? '';
      return [e.previewGlyph, words].where((part) => part.isNotEmpty).join(' ');
    }
    return '';
  }

  /// The kit icon a feature-owned type shows in a list row before its words; null when the feature gave none.
  static AppSvg? previewIconOfListWire(String wire) {
    for (final e in _featureContentTypes()) {
      if (e.listWire == wire) return e.previewIcon;
    }
    return null;
  }

  /// The preview glyph of the feature-owned type a list row names by its list `type` string; '' when no feature in this build owns it.
  static String previewGlyphOfListWire(String wire) {
    for (final e in _featureContentTypes()) {
      if (e.listWire == wire) return e.previewGlyph;
    }
    return '';
  }

  /// True when the body is a payload (JSON), never text to show.
  bool get bodyIsPayload => entry?.bodyIsPayload ?? false;

  /// The type for an incoming message's `type` string.
  static MessageContentType fromWire(String? raw) {
    switch (raw) {
      case 'image':
      case 'img':
      case 'gif':
        return image;
      case 'audio':
      case 'voice':
        return audio;
      case 'video':
        return video;
    }
    for (final e in _featureContentTypes()) {
      if (e.inboundWires.contains(raw)) return fromId(e.dbId);
    }
    return raw == null || _plainWires.contains(raw) ? text : unsupported;
  }

  /// The `type` strings of words and of a file; anything else that no feature claimed is [unsupported].
  static const Set<String> _plainWires = {'', 'text', 'message', 'file', 'pdf'};

  @override
  bool operator ==(Object other) =>
      other is MessageContentType && other.id == id;

  @override
  int get hashCode => id;

  @override
  String toString() => 'MessageContentType($id)';
}

/// A message type a feature owns (the CP request card). Register in
/// the `contentType` of its message renderer.
class MessageContentTypeEntry implements SlotEntry {
  const MessageContentTypeEntry({
    required this.id,
    required this.dbId,
    required this.sendWire,
    required this.listWire,
    required this.inboundWires,
    this.previewGlyph = '',
    this.previewLabel,
    this.previewIcon,
    this.bodyIsPayload = false,
    this.feature,
    this.order = 0,
  });

  /// Slot id (the feature's own name for the type).
  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;

  /// The integer the local database stores for this type. Never change it.
  final int dbId;

  /// `type` of a message this build sends.
  final String sendWire;

  /// The `type` string the chat widgets route to this type's renderer.
  final String listWire;

  /// Server `type` strings that arrive as this type.
  final List<String> inboundWires;

  final String previewGlyph;

  /// The words a list row shows after the glyph, in the language of the moment (a function, so it follows a change of language).
  final String Function()? previewLabel;

  /// A kit icon drawn before the words, grey, like the microphone of a voice message.
  final AppSvg? previewIcon;
  final bool bodyIsPayload;
}

/// The message types features add: a feature that owns one (the CP request card) puts `contentType` (`dbId`, `sendWire`,
/// `listWire`, `inboundWires`, `previewGlyph`, `bodyIsPayload`) in the data of its `chat.message_renderers` entry. Nothing
/// registers here, so a build without the feature knows nothing of the type.
Iterable<MessageContentTypeEntry> _featureContentTypes() sync* {
  for (final e in Places.entries('chat.message_renderers')) {
    final t = e.get<Map<String, Object?>>('contentType');
    final dbId = t?['dbId'];
    if (t == null || dbId is! int) continue;
    yield MessageContentTypeEntry(
      id: e.id,
      dbId: dbId,
      sendWire: '${t['sendWire']}',
      listWire: '${t['listWire']}',
      inboundWires: List<String>.from(t['inboundWires'] as List? ?? const []),
      previewGlyph: '${t['previewGlyph'] ?? ''}',
      previewLabel: t['previewLabel'] as String Function()?,
      previewIcon: t['previewIcon'] as AppSvg?,
      bodyIsPayload: t['bodyIsPayload'] == true,
      feature: e.feature,
    );
  }
}

/// Drift column converter: the type's [MessageContentType.id] (in SQL and in the data class's JSON).
class MessageContentTypeConverter extends TypeConverter<MessageContentType, int>
    with JsonTypeConverter2<MessageContentType, int, int> {
  const MessageContentTypeConverter();

  @override
  MessageContentType fromSql(int fromDb) => MessageContentType.fromId(fromDb);

  @override
  int toSql(MessageContentType value) => value.id;

  @override
  MessageContentType fromJson(int json) => MessageContentType.fromId(json);

  @override
  int toJson(MessageContentType value) => value.id;
}
