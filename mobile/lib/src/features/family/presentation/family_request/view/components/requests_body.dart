part of '../family_requests_page.dart';

class _RequestsBody extends StatelessWidget {
  const _RequestsBody({required this.data,
    required this.bloc,
    required this.familyId,
  });

  final List<FamilyRequestEntity>? data;
  final TakeActionBloc bloc;
  final String familyId;

  @override
  Widget build(BuildContext context) {
    return ListView.builder(
      itemCount: data?.length??0,
      physics: const AlwaysScrollableScrollPhysics(),
      padding: context.paddingAll(AppSpace.xs),
      itemBuilder: (context, index) {
        return _UserInfoRowBody(
          userEntity: data![index].user,
          endIcon: Row(
            children: [
              AppIconButton(
                icon: Icons.check_rounded,
                variant: AppButtonVariant.primary,
                semanticLabel: FamilyStrings.accept.tr(),
                onPressed: () => bloc.add(
                  FamilyTakeActionEvent(
                      status: '1',
                      reqId: '${data![index].id}',
                      userId: '${data![index].user.id}',
                      familyId: familyId),
                ),
              ),
              AppSpace.sm.wBox,
              AppIconButton(
                icon: Icons.close_rounded,
                variant: AppButtonVariant.secondary,
                color: AppRole.dangerText,
                semanticLabel: FamilyStrings.decline.tr(),
                onPressed: () => bloc.add(
                  FamilyTakeActionEvent(
                    status: '2',
                    reqId: '${data![index].id}',
                    userId: '${data![index].user.id}',
                    familyId: familyId
                  ),
                ),
              ),
            ],
          ),
        );
      },
    );
  }
}
