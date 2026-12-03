import 'package:general/src/features/payment_gateways/domain/base_repo/charge_agency_base_repo.dart';
import 'package:general/src/features/payment_gateways/charge_agency.dart';

import 'package:general/src/core/index.dart';
class GetAgencyInfoUC
    extends UseCaseWithParams<BaseResponse<ChargeAgencyInfoModel>,int? > {
  final ChargeAgencyBaseRepository repository;

  const GetAgencyInfoUC({required this.repository});

  @override
  ResultFuture<BaseResponse<ChargeAgencyInfoModel>> call(int? params) {
    return repository.fetchChargeAgency(params);
  }
}


