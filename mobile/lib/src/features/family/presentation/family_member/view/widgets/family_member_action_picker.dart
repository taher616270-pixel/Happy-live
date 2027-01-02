import 'package:general/src/features/family/family_strings.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/family/presentation/family_member/bloc/change_user_type/change_user_type_bloc.dart';
import 'package:general/src/features/family/presentation/family_member/bloc/remove_family_user/family_remove_user_bloc.dart';
import 'package:general/src/features/family/presentation/family_screen/bloc/show_family/show_family_bloc.dart';

/// Long-press on a family member: promote/demote admin or remove the member,
/// offered by the viewer's own role in the family.
void showFamilyMemberActionPicker({
  required BuildContext context,
  required bool amITheOwner,
  required bool amIAnAdmin,
  required int familyStatus,
  required String userId,
  required String familyId,
}) {
  final List<String> options = [];

  if (di<ShowFamilyBloc>().state.showFamilyEntity?.amIOwner ?? false) {
    // Owner can remove both admins and members
    if (familyStatus == 1) {
      options.add(FamilyStrings.removeAdmin);
    } else {
      options.add(FamilyStrings.addAdmin);
    }
    options.add(FamilyStrings.deleteMember);
  } else if (di<ShowFamilyBloc>().state.showFamilyEntity?.amIAdmin ?? false) {
    if (MyDataModel.getInstance().id.toString() == userId) {
      options.add(FamilyStrings.removeAdmin);
      options.add(FamilyStrings.deleteMember);
    } else if (familyStatus != 1) {
      options.add(FamilyStrings.deleteMember);
    }
  }

  if (options.isEmpty) {
    return;
  }

  showAppBottomSheet<void>(
    context,
    title: FamilyStrings.userOptionsLabel.tr(),
    child: Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        for (final option in options)
          AppListRow(
            title: option.tr(),
            chevron: false,
            danger: option == FamilyStrings.deleteMember,
            onTap: () async {
              Navigator.pop(context);
              if (option == FamilyStrings.removeAdmin || option == FamilyStrings.addAdmin) {
                di<ChangeUserTypeBloc>().add(
                  ChangeUserTypeEvent(
                    userId: userId,
                    type: option == FamilyStrings.removeAdmin ? '0' : '1',
                    familyId: familyId,
                  ),
                );
              } else if (option == FamilyStrings.deleteMember) {
                // removing a member cannot be taken back: ask first, and send nothing unless the answer is yes
                final bool sure = await AppConfirmDialog.show(
                  context,
                  title: FamilyStrings.deleteMember.tr(),
                  body: FamilyStrings.areYouSureRemoveMember.tr(),
                  danger: true,
                );
                if (sure) {
                  di<FamilyRemoveUserBloc>().add(RemoverFamilyUser(uId: userId, familyId: familyId));
                }
              }
            },
          ),
      ],
    ),
  );
}
