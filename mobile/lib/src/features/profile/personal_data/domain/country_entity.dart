import 'package:general/src/core/index.dart';

class CountryEntity extends Equatable {
  final int? id;
  final String? name;
  final String? photo;
  final String? lang;
  final String? phoneCode;
  final String? iso;
  final String? nameEn;
  final List<SupporterEntity>? supporters;  // ✅ new field

  const CountryEntity({
    this.id,
    this.name,
    this.photo,
    this.lang,
    this.phoneCode,
    this.iso,
    this.nameEn,
    this.supporters,
  });

  /// The plain values other features read through the `country.picker` place (they know no country type).
  Map<String, Object?> toPlain() => {
        'id': id,
        'name': name,
        'nameEn': nameEn,
        'photo': photo,
        'iso': iso,
        'phoneCode': phoneCode,
      };

  @override
  List<Object?> get props => [
    id,
    name,
    photo,
    lang,
    phoneCode,
    iso,
    nameEn,
    supporters,
  ];
}


class SupporterEntity extends Equatable {
  final int? id;
  final String? uid;
  final String? name;
  final String? avatar;
  final int? total;

  const SupporterEntity({
    this.id,
    this.uid,
    this.name,
    this.avatar,
    this.total,
  });

  @override
  List<Object?> get props => [id, uid, name, avatar, total];
}