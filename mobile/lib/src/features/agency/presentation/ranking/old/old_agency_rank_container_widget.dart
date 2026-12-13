import 'package:general/src/features/agency/agency_standing.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/agency/presentation/host_agency/bloc/manager_show_agency/show_agency_bloc.dart';
import 'package:general/src/features/agency/presentation/search_agency_screen/view/show_hosts_agency.dart';
import 'package:general/src/features/agency/domain/entity/agency_ranking_entity.dart';
import 'package:general/src/features/agency/agency_colors.dart';

class OldAgencyRankContainerWidget extends StatelessWidget {
  final List<AgencyRankingEntity>? agenciesEntity;
  final bool isRankRoom;
  final bool? isSender;
  final bool? isWealth;
  final Color? bgColor;

  const OldAgencyRankContainerWidget({
    required this.agenciesEntity,
    this.isRankRoom = false,
    super.key,
    this.bgColor,
    this.isSender,
    this.isWealth,
  });

  @override
  Widget build(BuildContext context) {
    return Column(
      children: [
        Container(
          width: MediaQuery.of(context).size.width,
          height: (agenciesEntity ?? []).isEmpty ||
                  (agenciesEntity ?? []).length <= 4
              ? 280.h
              : null,
          decoration: BoxDecoration(
              color: AppRole.surface,
              borderRadius: BorderRadius.only(
                topLeft: Radius.circular(AppRadius.sheet.r),
                topRight: Radius.circular(AppRadius.sheet.r),
              )),
          child: ListView.builder(
            shrinkWrap: true,
            physics: const NeverScrollableScrollPhysics(),
            padding: context.paddingOnly(
                bottom: 10.h, top: isRankRoom ? 20 : 0, start: 10, end: 10),
            itemBuilder: (context, index) {
              return UserInfoRankWidget(
                index: index + 4,
                agencyEntity: agenciesEntity?[index],
                isWealth: isWealth,
                isSender: isSender,
              );
            },
            itemCount: agenciesEntity?.length ?? 0,
          ),
        ),
        if (isRankRoom == true) 100.hBox,
      ],
    );
  }
}

class UserInfoRankWidget extends StatelessWidget {
  final AgencyRankingEntity? agencyEntity;
  final void Function()? onTap;
  final int index;
  final bool? isSender;
  final bool? isWealth;

  const UserInfoRankWidget({
    this.onTap,
    required this.agencyEntity,
    super.key,
    required this.index,
    required this.isWealth,
    required this.isSender,
  });

  int get _position => agencyEntity?.standing.rank ?? index;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: ColorManager.transparent,
      shadowColor: ColorManager.transparent,
      elevation: 0,
      child: InkWell(
        onTap: () {
          di<ShowAgencyBloc>().add(ShowAgencyEvent(
              agencyId: agencyEntity?.id ?? 0, isFirstLoading: true));
          Navigator.push(context, MaterialPageRoute(
            builder: (context) {
              return const ShowHostsAgency(
                agencyData: null,
                isProfile: true,
                // id: widget.data_?.myAgency?.id,
              );
            },
          ));
        },
        child: Container(
          padding: context.paddingSymmetric(horizontal: 5, vertical: 5),
          margin: context.paddingSymmetric(vertical: 3.0, horizontal: 10),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.center,
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              TextWidget(
                _position >= 10 ? '$_position' : '0$_position',
                style:
                    context.bodyLarge.size(12).w700.colorExt(AppRole.textSecondary),
              ),
              10.wBox,
              // the agency is an entity: a square with the shared corner ratio, not a circle (owner 11-16)
              EntityImage(
                boxFit: BoxFit.cover,
                image: agencyEntity?.img ?? "",
                name: agencyEntity?.name ?? '',
                size: 50,
              ),
              15.wBox,
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  mainAxisAlignment: MainAxisAlignment.center,
                  children: [
                    ConstrainedBox(
                      constraints: BoxConstraints(
                        maxWidth: 200.w,
                        minWidth: 1.w,
                      ),
                      child: TextWidget(
                        maxLines: 1,
                        agencyEntity?.name ?? "",
                        style: context.bodyMedium.w400
                            .colorExt(AppRole.textPrimary),
                      ),
                    ),
                    5.hBox,
                    PublicIdView(value: '${agencyEntity?.id ?? ""}', copyable: false, mainAxisAlignment: MainAxisAlignment.center, textStyle: context.bodyMedium
                          .size(12)
                          .colorExt(AppRole.textSecondary)
                          .w400),
                  ],
                ),
              ),
              5.wBox,
              AgencyStandingLabel(
                standing: agencyEntity?.standing ?? const AgencyStanding(),
                color: AgencyColors.gold3,
                // Gold reads as "this is a prize". The step is not a prize.
                gapColor: AppRole.surface,
                textStyle: context.bodyMedium.size(12).w700,
              ),
            ],
          ),
        ),
      ),
    );
  }

}
