part of 'package:general/src/features/agency/presentation/host_agency/view/component/agency_manager_screen/view/agency_manager_screen.dart';

class _HeaderBody extends StatelessWidget {
  const _HeaderBody({required this.state});

  final InformationAgencyState state;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: context.paddingAll(10),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              EntityImage(
                image: state.data?.img ?? '',
                name: state.data?.name ?? '',
                size: 65.w,
              ),
              15.wBox,
              Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  SizedBox(
                    width: ScreenUtil().screenWidth * 0.45,
                    child: Text(
                      state.data?.name ?? '',
                      style: context.bodyMedium.w600.size(14),
                      overflow: TextOverflow.ellipsis,
                    ),
                  ),
                  PublicIdView(value: state.data?.id.toString() ?? '', copyable: false != false, textStyle: context.bodyMedium.w500.size(10), mainAxisAlignment: MainAxisAlignment.start),
                ],
              ),
              const Spacer(),
              if (AgencyRoles.has(2)) ...[
                IconButton(
                  onPressed: () {
                    // This is the agency-wallet icon, not the host's personal
                    // salary — isMySalary: false routes WithdrawScreen into
                    // the agency-context labels/warning banner.
                    context.pushNamedRoute(
                      AgencyRoutes.withDrawScreen,
                      arguments: false,
                    );
                  },
                  icon: Image.asset(
                    AgencyAssets.agencyWallet,
                    color: ColorManager.textPrimary,
                    scale: 20,
                  ),
                ),
                IconButton(
                  onPressed: () {
                    context.pushNamedRoute(AgencyRoutes.updateHostAgencyScreen,
                        arguments: di<InformationAgencyBloc>().state.data);
                  },
                  icon: Icon(
                    Icons.edit,
                    color: ColorManager.textPrimary,
                  ),
                ),
              ]
            ],
          ),
          10.hBox,
        ],
      ),
    );
  }
}
