import 'package:equatable/equatable.dart';

import '../core/attribute_keys.dart';

/// Represents a participant in the audio room.
/// Replaces `UTDParticipant`.
class UTDParticipant extends Equatable {
  /// Unique user ID.
  final String id;

  /// Display name.
  final String name;

  /// Whether the participant's mic is enabled.
  final bool isMicEnabled;

  /// Whether the participant is currently speaking.
  final bool isSpeaking;

  /// Custom attributes (e.g. a frame key, a frame type, a colour name; the engine passes through whatever the app published).
  final Map<String, String> attributes;

  const UTDParticipant({
    required this.id,
    required this.name,
    this.isMicEnabled = false,
    this.isSpeaking = false,
    this.attributes = const {},
  });

  UTDParticipant copyWith({
    String? id,
    String? name,
    bool? isMicEnabled,
    bool? isSpeaking,
    Map<String, String>? attributes,
  }) {
    return UTDParticipant(
      id: id ?? this.id,
      name: name ?? this.name,
      isMicEnabled: isMicEnabled ?? this.isMicEnabled,
      isSpeaking: isSpeaking ?? this.isSpeaking,
      attributes: attributes ?? this.attributes,
    );
  }

  /// Name colour of the occupant (see [UTDAttributeKeys] for the key names).
  String? get nameColorName => UTDAttributeKeys.readNameColor(attributes);

  @override
  List<Object?> get props => [id, name, isMicEnabled, isSpeaking, attributes];
}
