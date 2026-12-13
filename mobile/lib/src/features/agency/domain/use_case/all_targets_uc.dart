import 'package:general/src/features/agency/agency.dart';
import 'package:general/src/features/agency/data/model/agency_target_model.dart';

import '../../../../core/index.dart';

class AllTargetsUC
    extends UseCaseWithoutParams<BaseResponse<List<AgencyTargetModel>>> {
  final AgencyBaseRepository repository;

  const AllTargetsUC({required this.repository});

  @override
  ResultFuture<BaseResponse<List<AgencyTargetModel>>> call() {
    return repository.allTargets();
  }
}
