import 'package:general/src/features/agency/agency.dart';

import '../../../../core/index.dart';
import 'package:general/src/components/agency_kit/charge_to_param.dart';
class ChargeToUC
    extends UseCaseWithParams<BaseResponse<ChargeModel>, ChargeToParam> {
  final AgencyBaseRepository repository;

  const ChargeToUC({required this.repository});

  @override
  ResultFuture<BaseResponse<ChargeModel>> call(params) {
    return repository.chargeTo(params);
  }
}
