import 'package:general/src/features/payment_gateways/charge_agency_params.dart';
import 'package:general/src/features/payment_gateways/domain/base_repo/charge_agency_base_repo.dart';

import 'package:general/src/features/payment_gateways/charge_agency.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/payment_gateways/charge_agency_params.dart';
class UpdateAgencyInfoUC extends UseCaseWithParams<
    BaseResponse<ChargeAgencyInfoModel>, UpdateChargeAgencyParam> {
  final ChargeAgencyBaseRepository repository;

  const UpdateAgencyInfoUC(
      {required this.repository});

  @override
  ResultFuture<BaseResponse<ChargeAgencyInfoModel>> call(params) {
    return repository.updateChargeAgency(params);
  }
}
