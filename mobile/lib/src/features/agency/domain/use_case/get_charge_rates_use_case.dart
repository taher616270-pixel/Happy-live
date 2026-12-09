import 'package:general/src/features/agency/data/model/charge_rates_model.dart';
import 'package:general/src/features/agency/domain/base_repository/agency_base_repository.dart';

import 'package:general/src/core/base/base_repository.dart';
import 'package:general/src/core/base/base_response.dart';
import 'package:general/src/core/base/base_use_case.dart';

class GetChargeRatesUseCase
    extends UseCaseWithoutParams<BaseResponse<ChargeRatesModel>> {
  final AgencyBaseRepository repository;

  const GetChargeRatesUseCase({required this.repository});

  @override
  ResultFuture<BaseResponse<ChargeRatesModel>> call() {
    return repository.getChargeRates();
  }
}
