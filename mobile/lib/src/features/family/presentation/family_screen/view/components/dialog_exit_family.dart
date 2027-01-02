part of '../family_screen.dart';

Future<void> _showExitFamilyDialog(BuildContext context) {
  return AppDialog.open(
    context: context,
    builder: (context) => AppDialog.animated(
      title: FamilyStrings.exitFamily.tr(),
      description: FamilyStrings.areYouSureToLeaveTheFamily.tr(),
      onTap: () {
        di<ExitFamilyBloc>().add(const ExitFamilyEvent());
        Navigator.pop(context);
      },
    ),
  );

}
