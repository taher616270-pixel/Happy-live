import 'package:general/src/core/base/user_fields.dart';
import 'package:general/src/core/entities/my_data_entity.dart';

/// `show_invite_code`: whether the signed-in user sees the invitation row in the profile menu.
const showInviteCodeField = UserField<bool>('show_invite_code', UserParsers.flag);

extension InvitationMyDataFields on MyDataEntity {
  bool? get showInviteCode => showInviteCodeField.of(extras);
}
