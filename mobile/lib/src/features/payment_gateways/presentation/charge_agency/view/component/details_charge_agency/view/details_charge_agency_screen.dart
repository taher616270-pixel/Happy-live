import 'package:general/src/components/id_look/decorated_id_view.dart';
import 'package:general/src/components/value_format/value_format.dart';
import 'package:general/src/components/id_look/id_look_entity.dart';
import 'package:general/src/features/payment_gateways/charge_agency_strings.dart';
import 'package:general/src/core/index.dart';
import 'package:intl/date_symbol_data_local.dart' as intl_symbols;
import 'package:intl/intl.dart' as intl;
import 'package:general/src/core/widgets/public_id/public_id_view.dart';
import 'package:general/src/features/payment_gateways/charge_agency.dart';
import 'package:general/src/features/payment_gateways/presentation/charge_agency/view/widgets/charge_agency_widgets.dart';
import 'package:general/src/features/payment_gateways/presentation/search_agency_screen/view/show_shipping_agency.dart';
import 'package:general/src/core/entities/my_data_entity.dart';


part 'component/tab_bar_body.dart';

part 'component/tab_bar_view_body.dart';

part 'widgets/custom_row_data.dart';

part 'widgets/transaction_details_bottom_sheet.dart';

class DetailsChargeAgency extends StatefulWidget {
  const DetailsChargeAgency({super.key});

  @override
  State<DetailsChargeAgency> createState() => _DetailsChargeAgencyState();
}

class _DetailsChargeAgencyState extends State<DetailsChargeAgency>
    with SingleTickerProviderStateMixin {
  final _detailsBloc = di<GetChargeAgencyDetailsBloc>();

  late final TabController _controller;
  final ValueNotifier<int> _filter = ValueNotifier<int>(0);

  @override
  void initState() {
    // the day headers are dated in the app's language: its date symbols are loaded once, then the list is drawn again
    intl_symbols.initializeDateFormatting(AppLanguage.code).then((_) {
      if (mounted) setState(() {});
    });
    _controller = TabController(length: 2, vsync: this);
    if (_detailsBloc.state.senderState != RequestState.loaded) {
      _detailsBloc
          .add(const GetChargeAgencyDetailsSenderEvent(isFirstLoading: true));
    }
    _detailsBloc.add(const SenderAddListenerEvent());
    _detailsBloc.add(const ReceiverAddListenerEvent());
    _controller.addListener(_listener);
    super.initState();
  }


  void _listener() {
    if (_controller.indexIsChanging && _controller.index == 1) {
    if (!_detailsBloc.state.receiverState.isLoaded) {
      _detailsBloc
          .add(const GetChargeAgencyDetailsReceiverEvent(isFirstLoading: true));
    }}
  }

  @override
  void dispose() {
    _controller.removeListener(_listener);
    _controller.dispose();
    _filter.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return AppScaffold(
      backgroundColor: ColorManager.scaffoldBg,
      title: ChargeAgencyStrings.operationsLog.tr(),
      body: Column(
        children: [
          _TabBarBody(controller: _controller),
          ValueListenableBuilder<int>(
            valueListenable: _filter,
            builder: (context, filter, _) => SizedBox(
              height: 48.h,
              child: ListView(
                scrollDirection: Axis.horizontal,
                padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w, vertical: AppSpace.sm.h),
                children: [
                  for (final (i, label) in [(0, ChargeAgencyStrings.all), (1, ChargeAgencyStrings.users), (2, ChargeAgencyStrings.agencies)])
                    Padding(
                      padding: EdgeInsetsDirectional.only(end: AppSpace.sm.w),
                      child: GestureDetector(
                        onTap: () => _filter.value = i,
                        child: AppChip(label: label, translate: true, tone: filter == i ? AppChipTone.accent : AppChipTone.neutral),
                      ),
                    ),
                ],
              ),
            ),
          ),
          Expanded(
            child: BlocBuilder<GetChargeAgencyDetailsBloc,
                GetChargeAgencyDetailsStates>(
              bloc: _detailsBloc,
              buildWhen: (prev, curr) => prev.senderState != curr.senderState || prev.receiverState != curr.receiverState || prev.senderData != curr.senderData || prev.receiverData != curr.receiverData,
              builder: (context, state) {
                return ValueListenableBuilder<int>(
                  valueListenable: _filter,
                  builder: (context, _, __) => AppTabPages(
                  controller: _controller,
                  children: [
                    AppAsyncView(
                      reqState: state.senderState,
                      title: ChargeAgencyStrings.noOperationsYet.tr(),
                      subTitle: ChargeAgencyStrings.noDetailsReportsSubTitle.tr(),
                      isBlock: ChargeAgencyStrings.detailsLoadFailed,
                      onTap: () {
                        _detailsBloc
                            .add(const GetChargeAgencyDetailsSenderEvent());
                      },
                      child: _TabBarViewBody(
                        filter: _filter.value,
                        loadingMore: state.senderState == RequestState.loaded && state.senderCurrentPage < state.senderLastPage,
                        scrollController: state.senderScrollCtrl,
                        data: state.senderData,
                        type: false,
                      ),
                    ),
                    AppAsyncView(
                      reqState: state.receiverState,
                      title: ChargeAgencyStrings.noOperationsYet.tr(),
                      subTitle: ChargeAgencyStrings.noDetailsReportsSubTitle.tr(),
                      isBlock: ChargeAgencyStrings.detailsLoadFailed,
                      onTap: () {
                        _detailsBloc
                            .add(const GetChargeAgencyDetailsReceiverEvent());
                      },
                      child: _TabBarViewBody(
                        filter: _filter.value,
                        loadingMore: state.receiverState == RequestState.loaded && state.receiverCurrentPage < state.receiverLastPage,
                        scrollController: state.receiverScrollCtrl,
                        data: state.receiverData,
                        type: true,
                      ),
                    ),
                  ],
                ));
              },
            ),
          )
        ],
      ),
    );
  }
}
