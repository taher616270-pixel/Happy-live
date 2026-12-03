import 'package:equatable/equatable.dart';

/// How a user's ID is painted: the colour and the effect of the special ID they wear (and the legacy picture).
class ImageColorEntity extends Equatable {
  final int? id;
  final String? name;
  final String? image;
  final String? color;

  /// Wire name of the special-ID effect (`glow`...); null/unknown = static.
  final String? animation;
  final String? createdAt;
  final String? updatedAt;

  const ImageColorEntity({
    this.id,
    this.name,
    this.image,
    this.color,
    this.animation,
    this.createdAt,
    this.updatedAt,
  });

  @override
  List<Object?> get props => [
        id,
        name,
        image,
        color,
        animation,
        createdAt,
        updatedAt,
      ];
}
