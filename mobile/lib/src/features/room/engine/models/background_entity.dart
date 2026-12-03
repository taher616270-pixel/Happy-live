import 'package:equatable/equatable.dart';

class BackGroundEntity extends Equatable {
  final int id;
  final String img;

  /// When an uploaded background stops being usable (`expair`); null for the
  /// store catalog, which does not expire.
  final DateTime? expiresAt;

  const BackGroundEntity({required this.id, required this.img, this.expiresAt});

  @override
  List<Object?> get props => [id, img, expiresAt];
}
