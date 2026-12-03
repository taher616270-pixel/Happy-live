import 'package:general/src/components/id_look/decorated_id_view.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/payment_gateways/presentation/charge_agency/open_agency_owner_chat.dart';
import 'package:general/src/features/payment_gateways/charge_agency_salary_gate.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/features/payment_gateways/charge_agency_params.dart';
import 'package:general/src/features/payment_gateways/charge_agency_strings.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/widgets/public_id/public_id_view.dart';
import 'package:general/src/features/payment_gateways/charge_agency.dart';
import 'package:general/src/features/payment_gateways/presentation/charge_agency/agency_payment_methods_section.dart';
import 'package:general/src/features/payment_gateways/presentation/search_agency_screen/view/show_shipping_agency.dart';

import 'package:general/src/features/payment_gateways/charge_agency_params.dart';
import 'package:general/src/features/payment_gateways/charge_agency_routes.dart';

part 'component/communication_button_body.dart';

part 'component/withdrawal_button_body.dart';

part 'widgets/card_shipping_agent.dart';

class HostWithdrawelScreen extends StatefulWidget {
  final CoinsScreenParam param;

  const HostWithdrawelScreen({
    super.key,
    required this.param,
  });

  @override
  State<HostWithdrawelScreen> createState() => _HostWithdrawelScreenState();
}

class _HostWithdrawelScreenState extends State<HostWithdrawelScreen> {
  final _agentsFullDataBloc = di<GetShippingAgentsFullDataModelBloc>();
  final _scrollController = ScrollController();

  @override
  void initState() {
    super.initState();

    if (!_agentsFullDataBloc.state.status.isLoaded) {
      _agentsFullDataBloc.add(const GetAgentsFullData(isFirstLoading: true));
    }

    _scrollController.addListener(_onScroll);
  }

  void _onScroll() {
    if (_scrollController.position.pixels >=
        _scrollController.position.maxScrollExtent - 200) {
      _agentsFullDataBloc.add(const LoadMoreAgentsFullData());
    }
  }

  @override
  void dispose() {
    _scrollController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return AppScaffold(
      backgroundColor: ColorManager.scaffoldBg,
      appBar: AppBarWidget(
        // the list of the coins screen is the agencies one buys coins from; "Withdrawal" is only the salary-withdrawal flow
        title: (widget.param.isFromCoinsScreen == true ? ChargeAgencyStrings.shippingAgents : ChargeAgencyStrings.withdrawal).tr(),
        iconColor: AppRole.textPrimary,
        titleStyle: context.bodyMedium.bold.colorExt(ColorManager.textPrimary),
      ),
      body: BlocBuilder<GetShippingAgentsFullDataModelBloc,
          GetShippingAgentsFullDataModelState>(
        bloc: _agentsFullDataBloc,
        buildWhen: (prev, curr) =>
            prev.status != curr.status ||
            prev.data != curr.data ||
            prev.isPaginating != curr.isPaginating,
        builder: (context, state) {
          return RefreshIndicator(
            onRefresh: () async {
              _agentsFullDataBloc.add(const GetAgentsFullData());
            },
            child: ListView(
              controller: _scrollController,
              padding: context.paddingSymmetric(horizontal: 20),
              children: [
                AppAsyncView(
                  reqState: state.status,
                  title: ChargeAgencyStrings.noAgentsTitle.tr(),
                  subTitle: ChargeAgencyStrings.noAgentsSubTitle.tr(),
                  child: ListView.builder(
                    shrinkWrap: true,
                    physics: const NeverScrollableScrollPhysics(),
                    itemCount: state.data.length,
                    itemBuilder: (context, index) {
                      return CardShippingAgent(
                        isDollarsValue: widget.param.isFromCoinsScreen,
                        shippingAgentsFullDataEntity: state.data[index],
                        stopTransferButton: widget.param.stopTransferButton,
                      );
                    },
                  ),
                  onTap: () {
                    _agentsFullDataBloc.add(const GetAgentsFullData());
                  },
                ),
                if (state.isPaginating)
                  const AppLoading.inline(),
              ],
            ),
          );
        },
      ),
      floatingActionButton: (widget.param.isFromCoinsScreen == true)
          ? const SizedBox()
          : AppFab(
              icon: Icons.search,
              semanticLabel: StringManager.search.tr(),
              onPressed: () => _agentsFullDataBloc.add(
                const GetAgentsFullData(),
              ),
            ),
    );
  }
}
