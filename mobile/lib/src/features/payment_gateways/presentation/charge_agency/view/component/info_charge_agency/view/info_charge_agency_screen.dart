import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/features/payment_gateways/charge_agency_strings.dart';
import 'dart:io';
import 'package:flutter/cupertino.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/payment_gateways/charge_agency.dart';
import 'package:general/src/features/payment_gateways/presentation/charge_agency/agency_payment_methods_section.dart';

part 'components/pick_image_body.dart';
part 'components/save_button_body.dart';

class InfoChargeAgencyScreen extends StatefulWidget {
  const InfoChargeAgencyScreen({super.key});

  @override
  State<InfoChargeAgencyScreen> createState() => _InfoChargeAgencyScreenState();
}

class _InfoChargeAgencyScreenState extends State<InfoChargeAgencyScreen> {
  final _updateBloc = di<UpdateChargeAgencyBloc>();
  final _getChargeAgencyBloc = di<GetChargeAgencyBloc>();

  @override
  void initState() {
    _updateBloc.add(SetNameEvent(
      name: _getChargeAgencyBloc.state.myChargeAgencyData?.name ?? '',
    ));

    // opened first (a link, a restart): the card is asked for here, the home screen is not the only one that loads it
    if (!_getChargeAgencyBloc.state.requestState.isLoaded) {
      _getChargeAgencyBloc.add(const GetChargeAgencyEvent());
    }
    super.initState();
  }

  @override
  void dispose() {
    if (_updateBloc.state.pathImg.isNotEmpty) {
      _updateBloc.add(const UnPickImageEvent());
    }
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return AppScaffold(
      backgroundColor: ColorManager.scaffoldBg,
      title: ChargeAgencyStrings.information.tr(),
      body: BlocBuilder<GetChargeAgencyBloc, GetChargeAgencyStates>(
        bloc: _getChargeAgencyBloc,
        buildWhen: (prev, curr) => prev.requestState != curr.requestState || prev.myChargeAgencyData != curr.myChargeAgencyData || prev.data != curr.data,
        builder: (context, state) {
          if (state.requestState.isLoaded) {
            _updateBloc.add(SetNameEvent(name: state.myChargeAgencyData?.name ?? ''));
          }

          return AppAsyncView(
            reqState: state.requestState,
            title: '',
            subTitle: '',
            child: BlocBuilder<UpdateChargeAgencyBloc, UpdateChargeAgencyState>(
              bloc: _updateBloc,
              buildWhen: (prev, curr) => prev.textEditingController != curr.textEditingController,
              builder: (context, state) {
                return ListView(
                  physics: const AlwaysScrollableScrollPhysics(),
                  padding: EdgeInsets.all(AppSpace.lg.w),
                  children: [
                        AppSpace.lg.hBox,
                        AppCard(
                          padding: EdgeInsets.all(AppSpace.lg.w),
                          child: Center(child: _PickImageBody(bloc: _updateBloc, state: _getChargeAgencyBloc.state)),
                        ),
                        AppSpace.md.hBox,
                        AppCard(
                          child: AppListRow(
                            title: ChargeAgencyStrings.nameAgency.tr(),
                            subtitle: _getChargeAgencyBloc.state.myChargeAgencyData?.name ?? '',
                            icon: Icons.edit_outlined,
                            onTap: () {
                            AppDialog.open(
                              context: context,
                              builder: (context) => AppDialog.animated(
                                onTap: () {
                                  di<UpdateChargeAgencyBloc>().add(
                                    UpdateChargeAgencyEvent(
                                      context: context,
                                      agencyId:
                                          _getChargeAgencyBloc.state.data?.id ??
                                              0,
                                    ),
                                  );
                                  Navigator.pop(context);
                                },
                                title: ChargeAgencyStrings.nameAgency.tr(),
                                child: AppTextField.styled(
                                  ChargeAgencyStrings.nameAgency.tr(),
                                  controller:
                                      _updateBloc.state.textEditingController,
                                  fillColor: AppRole.textPrimary
                                      .withValues(alpha: 0.1),
                                  contentPadding:
                                      context.paddingSymmetric(horizontal: 20),
                                  textColor: ColorManager.textPrimary,
                                ),
                              ),
                            );
                            },
                          ),
                        ),
                        AppSpace.md.hBox,
                        AppCard(padding: EdgeInsets.all(AppSpace.md.w), child: const AgencyPaymentMethodsEditor()),
                  ],
                );
              },
            ),
          );
        },
      ),
      bottomNavigationBar: Padding(
        padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w, vertical: AppSpace.md.h),
        child: SaveButtonBody(
          bloc: _updateBloc,
          state: _getChargeAgencyBloc.state,
        ),
      ),
    );
  }
}
