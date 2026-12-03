import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/payment_gateways/charge_agency.dart';
import 'package:general/src/features/payment_gateways/charge_agency_routes.dart';
import 'package:general/src/features/payment_gateways/charge_agency_strings.dart';
import 'package:general/src/features/payment_gateways/agency_wallet/agency_wallet_api.dart';
import 'package:general/src/features/payment_gateways/presentation/agency_wallet/agency_wallet_home.dart';

/// "Charge Agency": what the agent of a charge agency sees first. It loads the agency and hands the wallet its identity and its balance ([AgencyWalletHome]: the
/// balance card with the top-up inside it, transfer and withdraw, the figures of a period, the history in the bar); it draws the loading, the error and the
/// no-agency states itself, because the wallet has no data to draw for them.
class ChargeAgencyScreen extends StatefulWidget {
  const ChargeAgencyScreen({super.key});

  @override
  State<ChargeAgencyScreen> createState() => _ChargeAgencyScreenState();
}

class _ChargeAgencyScreenState extends State<ChargeAgencyScreen> {
  final _agencyBloc = di<GetChargeAgencyBloc>();

  @override
  void initState() {
    super.initState();
    _agencyBloc.add(GetChargeAgencyEvent(isFirstLoading: _agencyBloc.state.myChargeAgencyData == null));
  }

  Future<void> _refresh() async {
    _agencyBloc.add(const GetChargeAgencyEvent());
    Places.call('wallet.balance', {'op': 'refresh'});
  }

  void _open(String route, {Object? arguments}) => Navigator.pushNamed(context, route, arguments: arguments);

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<GetChargeAgencyBloc, GetChargeAgencyStates>(
      bloc: _agencyBloc,
      buildWhen: (prev, curr) => prev.requestState != curr.requestState || prev.myChargeAgencyData != curr.myChargeAgencyData,
      builder: (context, state) {
        final agency = state.myChargeAgencyData;
        if (agency == null) {
          return AppScaffold(
            title: ChargeAgencyStrings.chargeAgency.tr(),
            backgroundColor: ColorManager.scaffoldBg,
            body: state.requestState == RequestState.error
                ? AppErrorView(message: state.message, onRetry: () => _agencyBloc.add(const GetChargeAgencyEvent(isFirstLoading: true)))
                : const ChargeAgencySkeleton(),
          );
        }
        if ((agency.id ?? 0) <= 0) {
          return AppScaffold(
            title: ChargeAgencyStrings.chargeAgency.tr(),
            backgroundColor: ColorManager.scaffoldBg,
            body: AppEmptyState(icon: Icons.storefront_outlined, title: ChargeAgencyStrings.noAgencyLinked.tr()),
          );
        }
        // the wallet of the agency (owner 2026-11-18): the balance card with the top-up inside it, transfer and withdraw, the figures of a period; the history is the bar's icon
        return AgencyWalletHome(
          gateway: di<AgencyWalletGateway>(),
          uploader: di<ReceiptUploader>(),
          name: agency.name ?? '',
          image: agency.img ?? '',
          agencyId: agency.id ?? 0,
          balance: agency.coins ?? 0,
          frozen: agency.isFrozen,
          frozenMessage: agency.frozenMessage,
          onEditData: () => _open(ChargeAgencyRoutes.infoChargeAgencyScreen),
          onRefresh: _refresh,
        );
      },
    );
  }
}

/// The skeleton of the home while it loads: the identity card, the balance card and a two-row card; no bottom bar.
class ChargeAgencySkeleton extends StatelessWidget {
  const ChargeAgencySkeleton({super.key});

  @override
  Widget build(BuildContext context) {
    return ListView(
      physics: const NeverScrollableScrollPhysics(),
      padding: EdgeInsets.all(AppSpace.lg.w),
      children: [
        AppCard(
          padding: EdgeInsets.all(AppSpace.lg.w),
          child: Row(
            children: [
              const AppSkeleton.circle(size: 64),
              AppSpace.md.wBox,
              const Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [AppSkeleton(width: 140, height: 18), AppSkeleton(width: 90, height: 14)])),
            ],
          ),
        ),
        AppSpace.md.hBox,
        AppCard(
          padding: EdgeInsets.all(AppSpace.lg.w),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              const AppSkeleton(width: 120, height: 14),
              AppSpace.md.hBox,
              const AppSkeleton(width: 200, height: 44),
              AppSpace.lg.hBox,
              const AppSkeleton(height: 52, radius: AppRadius.lg),
            ],
          ),
        ),
        AppSpace.md.hBox,
        AppCard(
          padding: EdgeInsets.all(AppSpace.lg.w),
          child: Column(
            children: [
              const AppSkeleton(height: 40),
              AppSpace.md.hBox,
              const AppSkeleton(height: 40),
            ],
          ),
        ),
      ],
    );
  }
}
