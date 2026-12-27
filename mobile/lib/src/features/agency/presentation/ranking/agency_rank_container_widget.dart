import 'package:general/src/features/agency/agency_standing.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/agency/presentation/host_agency/bloc/manager_show_agency/show_agency_bloc.dart';
import 'package:general/src/features/agency/presentation/search_agency_screen/view/show_hosts_agency.dart';
import 'package:general/src/features/agency/domain/entity/agency_ranking_entity.dart';

class AgencyRankContainerWidget extends StatelessWidget {
  final List<AgencyRankingEntity>? agenciesEntity;
  final bool isRankRoom;
  final bool? isSender;
  final bool? isWealth;
  final Color? bgColor;

  const AgencyRankContainerWidget({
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
              ? 350.h
              : null,
          margin: EdgeInsets.symmetric(horizontal: AppSpace.md.w),
          decoration: BoxDecoration(
            color: bgColor,
            border: Border.all(color: AppRole.surface),
            borderRadius: BorderRadius.only(
              topLeft: Radius.circular(AppRadius.sheet.r),
              topRight: Radius.circular(AppRadius.sheet.r),
            ),
          ),
          child: ListView.separated(
            shrinkWrap: true,
            physics: const NeverScrollableScrollPhysics(),
            separatorBuilder: (context, index) => Padding(
              padding: EdgeInsets.symmetric(horizontal: AppSpace.xxxl.w),
              child: AppDivider(
                color: AppRole.surface.withValues(alpha: .5),
              ),
            ),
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

  /// The server now stamps a position on every board row. [index] stays as the
  /// fallback for the rows that predate it.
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
                style: context.bodyLarge
                    .size(12)
                    .w700
                    .colorExt(AppRole.textPrimary),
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
                          .colorExt(AppRole.textPrimary)
                          .w400),
                  ],
                ),
              ),
              5.wBox,
              // An agency's takings are its own business. Only its owner or
              // manager sees a figure here; everyone else sees the position
              // and the name.
              AgencyStandingLabel(
                standing: agencyEntity?.standing ?? const AgencyStanding(),
                color: AppRole.textPrimary,
                // The panel behind this row is the board's dark colour - its
                // own border and dividers are white. The step follows them.
                gapColor: AppRole.surface,
                textStyle: context.bodyMedium.size(11).w700,
              ),
            ],
          ),
        ),
      ),
    );
  }

}
