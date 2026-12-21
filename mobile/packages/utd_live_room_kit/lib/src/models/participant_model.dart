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

  /// Custom attributes (whatever the app published: avatar, frame, name color, ...).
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

  /// Name colour of the occupant: the short key, else the older long one.
  String? get nameColorName => UTDAttributeKeys.readNameColor(attributes);

  @override
  List<Object?> get props => [id, name, isMicEnabled, isSpeaking, attributes];
}
