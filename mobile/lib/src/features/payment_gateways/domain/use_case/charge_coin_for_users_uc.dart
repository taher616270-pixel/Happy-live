import 'package:general/src/features/payment_gateways/domain/base_repo/charge_agency_base_repo.dart';

import 'package:general/src/core/index.dart';
import 'package:general/src/components/agency_kit/charge_to_param.dart';
class ChargeCoinForUserUC
    extends UseCaseWithParams<String, ChargeToParam> {
  final ChargeAgencyBaseRepository repository;

  const ChargeCoinForUserUC({required this.repository});

  @override
  ResultFuture<String> call(params) {
    return repository.chargeCoinForUsers(params);
  }
}


