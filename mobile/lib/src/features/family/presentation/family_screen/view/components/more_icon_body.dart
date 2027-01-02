
part of '../family_screen.dart';

class MoreIconBody extends StatelessWidget {
  final ShowFamilyEntity? familyEntity;
  final Color? iconColor;
  final bool isNewRequest;
  final bool onCover;

  const MoreIconBody(
      {required this.familyEntity,
      this.onCover = false,
      required this.iconColor,
      super.key,
      required this.isNewRequest});

  @override
  Widget build(BuildContext context) {
    return PopupMenuButton(
      color: AppRole.surface,
      elevation: 3.0,
      padding: context.paddingZero(),
      tooltip: FamilyStrings.moreOptions.tr(),
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(AppRadius.sm.r)),
      itemBuilder: (_) => [
        if (familyEntity!.amIOwner == true && familyEntity!.id.toString()==
            '${MyDataModel.getInstance().familyId}') ...{
          popUpItemWidget(
            title: FamilyStrings.edit.tr(),
            icon: Icons.edit_square,
            context: context,
            onTap: () {
              Navigator.pushNamed(context, FamilyRoutes.createFamilyScreen,
                  arguments: CreateFamilyParam(
                    data: familyEntity!,
                  ));
            },
          ),
        },
        if (familyEntity!.amIOwner == true && familyEntity!.id.toString()==
            '${MyDataModel.getInstance().familyId}') ...{
          popUpItemWidget(
              title: FamilyStrings.deleteFamily.tr(),
              icon: Icons.delete,
              context: context,
              onTap: () => {
                    AppDialog.open(
                        context: context,
                        builder: (_) => AppDialog.animated(
                              title: FamilyStrings.deleteFamily.tr(),
                              description:
                                  FamilyStrings.areYouSureDeleteFamily.tr(),
                              conText: FamilyStrings.done.tr(),
                              onTap: () {
                                di<DeleteFamilyBloc>().add(DeleteFamilyEvent(
                                    id: (familyEntity?.id ?? 0).toString()));
                              },
                            )
                        )
                  }),
        },
        if (familyEntity!.amIOwner == false && familyEntity!.id.toString()==
            '${MyDataModel.getInstance().familyId}') ...{
          popUpItemWidget(
            title: FamilyStrings.exitFamily.tr(),
            context: context,
            icon: Icons.login,
            onTap: () => _showExitFamilyDialog(context),
          ),
        },
        if (familyEntity != null &&
            familyEntity!.id.toString() != '${MyDataModel.getInstance().familyId}') ...{
          popUpItemWidget(
            title: FamilyStrings.reportFamily.tr(),
            context: context,
            icon: Icons.flag_outlined,
            onTap: () => _showReportSheet(context, familyEntity!.id ?? 0),
          ),
        },
        if (familyEntity != null &&
            (familyEntity!.amIOwner! || familyEntity!.amIAdmin!) && familyEntity!.id.toString()==
            '${MyDataModel.getInstance().familyId}') ...{
          popUpItemWidget(
            title: FamilyStrings.joinRequests.tr(),
            context: context,
            numOfRequests: familyEntity!.numOfRequests.toString(),
            showNotificationNum: true,
            icon: Icons.notifications,
            onTap: () => Navigator.pushNamed(
              context,
              FamilyRoutes.familyRequests,
              arguments: familyEntity!.id.toString(),
            ),
          ),
        },
      ],
      // the same 40dp disc in a 48dp touch area as the back arrow on the other side
      child: SizedBox(
        key: const ValueKey('family_more_button'),
        width: 48,
        height: 48,
        child: Center(
          child: Container(
            width: 40,
            height: 40,
            alignment: Alignment.center,
            decoration: BoxDecoration(
              color: onCover ? AppRole.coverScrim : ColorManager.transparent,
              border: onCover ? Border.all(color: AppRole.coverScrimBorder) : null,
              shape: BoxShape.circle,
            ),
            child: Icon(Icons.more_vert, color: iconColor),
          ),
        ),
      ),
    );
  }
}

const _reportReasons = <String, String>{
  'abuse': FamilyStrings.reportAbuse,
  'inappropriate_content': FamilyStrings.reportInappropriate,
  'fraud': FamilyStrings.reportFraud,
  'spam': FamilyStrings.reportSpam,
  'other': FamilyStrings.reportOther,
};

void _showReportSheet(BuildContext context, int familyId) {
  showAppBottomSheet<void>(
    context,
    title: FamilyStrings.reportReasonTitle.tr(),
    child: Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        for (final entry in _reportReasons.entries)
          AppListRow(
            title: entry.value.tr(),
            onTap: () async {
              Navigator.pop(context);
              final result = await di<ReportFamilyUC>()(ReportFamilyParameter(familyId: familyId, reason: entry.key));
              if (!context.mounted) return;
              result.fold(
                (failure) => AppToast.error(context, NetworkExceptions.getErrorMessage(failure)),
                (message) => AppToast.success(context, message),
              );
            },
          ),
      ],
    ),
  );
}
