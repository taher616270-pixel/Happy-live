import 'package:general/src/components/id_look/id_look_entity.dart';
import 'package:equatable/equatable.dart';

class TestMallBagParam extends Equatable {
  final String? image;
  final String? svg;
  final String? type;
  final String? name;

  /// A kind's value being previewed: its value and look.
  final String? idValue;
  final ImageColorEntity? idStyle;

  const TestMallBagParam(
      {this.image,
      this.svg,
      this.type,
      this.name,
      this.idValue,
      this.idStyle});

  @override
  List<Object?> get props => [image, svg, type, name, idValue, idStyle];
}
