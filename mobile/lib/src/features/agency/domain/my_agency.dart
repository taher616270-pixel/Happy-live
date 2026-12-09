import 'package:equatable/equatable.dart';
import 'package:general/src/core/base/user_fields.dart';
import 'package:general/src/core/entities/my_data_entity.dart';
import 'package:general/src/core/entities/user_entity.dart';
import 'package:general/src/core/utils/methods.dart';

/// The agency a user belongs to, as the server sends it under `agency`.
class MyHostsAgencyEntity extends Equatable {
  final int? id;
  final String? name;
  final String? notice;
  final String? img;
  final int? memberCount;

  const MyHostsAgencyEntity({this.id, this.name, this.notice, this.img, this.memberCount});

  factory MyHostsAgencyEntity.fromJson(Map<String, dynamic> json) => MyHostsAgencyEntity(
        id: parseValue<int>(json['id'], 0),
        name: parseValue<String>(json['name'], ''),
        notice: parseValue<String>(json['notice'], ''),
        img: parseValue<String>(json['image'], ''),
        memberCount: parseValue<int>(json['member_count'], 0),
      );

  @override
  List<Object?> get props => [name, notice, img, id, memberCount];
}

/// `agency`: the user's agency; absent or empty for a user in none.
final myAgencyField = UserField<MyHostsAgencyEntity>(
  'agency',
  (raw) => raw is Map<String, dynamic> && raw.isNotEmpty ? MyHostsAgencyEntity.fromJson(raw) : null,
);

extension AgencyMyDataFields on MyDataEntity {
  MyHostsAgencyEntity? get myAgencyModel => myAgencyField.of(extras);
}

extension AgencyUserFields on UserEntity {
  MyHostsAgencyEntity? get myAgency => myAgencyField.of(extras);
}
