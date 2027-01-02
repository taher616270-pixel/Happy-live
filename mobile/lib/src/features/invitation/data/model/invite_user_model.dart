import 'package:general/src/core/index.dart';
import 'package:general/src/features/invitation/domain/entities/invite_user_entity.dart';
import 'package:general/src/features/invitation/invitation_number.dart';

class InvitationUsersModel extends InvitationUsersEntity {
  const InvitationUsersModel({
    required super.invitedId,
    required super.userCharge,
    required super.parentPercentage,
    required super.date,
    required super.image,
    required super.name,
  });

  /// MySQL decimals reach the app as strings ("100.00", "2.50"): `int.tryParse` would turn them into 0, and rounding them would print a
  /// rate of 2.5% as 3%. The amount and the rate are read as the numbers they hold.
  factory InvitationUsersModel.fromMap(Map<String, dynamic> map) {
    return InvitationUsersModel(
      invitedId: parseValue<String>(map['user']?['uid'], ''),
      name: parseValue<String>(map['user']?['name'], ''),
      userCharge: InvitationNumber.read(map['user_charge']),
      parentPercentage: InvitationNumber.read(map['parent_percentage']),
      date: parseValue<String>(map['updated_at'], ''),
      image: parseValue<String>(map['user']?['profile']?['image'], ''),
    );
  }
}
