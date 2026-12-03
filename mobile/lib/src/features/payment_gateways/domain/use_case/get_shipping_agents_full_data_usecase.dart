import 'package:general/src/features/payment_gateways/charge_agency_params.dart';
import 'package:general/src/features/payment_gateways/domain/base_repo/charge_agency_base_repo.dart';
import 'package:general/src/features/payment_gateways/charge_agency.dart';

import 'package:general/src/core/index.dart';
import 'package:general/src/features/payment_gateways/charge_agency_params.dart';

class GetShippingAgentsFullDataUC extends UseCaseWithParams<
    BaseResponse<List<ShippingAgentsFullDataModel>>,
    FetchShippingAgentsFullDataModelParam?> {
  final ChargeAgencyBaseRepository repository;

  const GetShippingAgentsFullDataUC({required this.repository});

  @override
  ResultFuture<BaseResponse<List<ShippingAgentsFullDataModel>>> call(params) {
    return repository.fetchShippingAgentsFullDataModel(params);
  }
}
