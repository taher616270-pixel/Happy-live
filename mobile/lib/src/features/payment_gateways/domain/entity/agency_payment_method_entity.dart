import 'package:equatable/equatable.dart';

/// One payment method of a charging agent: a free name the agent typed (his own text, never translated) and the picture he uploaded.
class AgencyPaymentMethodEntity extends Equatable {
  final int id;
  final String name;
  final String image;
  final int sort;

  const AgencyPaymentMethodEntity({required this.id, required this.name, required this.image, this.sort = 0});

  @override
  List<Object?> get props => [id, name, image, sort];
}
