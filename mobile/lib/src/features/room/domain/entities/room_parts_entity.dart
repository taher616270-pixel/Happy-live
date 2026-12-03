import 'package:general/src/core/index.dart';

/// The small records a listing card carries besides its own fields: the country, the game and the agency a row names.
class CountryRoomEntity extends Equatable {
  final int id;
  final String name;
  final String flag;
  final String phoneCode;
  final String lang;
  final String iso;

  const CountryRoomEntity({
    required this.id,
    required this.phoneCode,
    required this.lang,
    required this.name,
    required this.flag,
    this.iso = '',
  });

  @override
  List<Object?> get props => [id, name, flag, phoneCode, lang, iso];
}

class GameEntity extends Equatable {
  final int? id;
  final String? name;
  final String? image;
  final String? url;
  final int? highSafety;

  const GameEntity({
    this.id,
    this.name,
    this.image,
    this.url,
    this.highSafety,
  });

  @override
  List<Object?> get props => [
        id,
        name,
        image,
        url,
        highSafety,
      ];
}

class AgencyEntity extends Equatable {
  final int id;
  final String name;

  const AgencyEntity({
    required this.id,
    required this.name,
  });

  @override
  List<Object?> get props => [id, name];
}
