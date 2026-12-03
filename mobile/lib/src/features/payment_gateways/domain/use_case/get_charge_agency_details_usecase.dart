import 'package:general/src/features/payment_gateways/charge_agency_params.dart';
import 'package:general/src/features/payment_gateways/domain/base_repo/charge_agency_base_repo.dart';
import 'package:general/src/features/payment_gateways/charge_agency.dart';

import 'package:general/src/core/index.dart';
import 'package:general/src/features/payment_gateways/charge_agency_params.dart';
class GetChargeAgencyDetailsUC
    extends UseCaseWithParams<BaseResponse<List<DetailsChargeAgencyModel>>,FetchChargeAgencyDetailsParam> {
  final ChargeAgencyBaseRepository repository;

  const GetChargeAgencyDetailsUC({required this.repository});

  @override
  ResultFuture<BaseResponse<List<DetailsChargeAgencyModel>>> call(params) {
    return repository.fetchChargeAgencyDetails(params);
  }
}


