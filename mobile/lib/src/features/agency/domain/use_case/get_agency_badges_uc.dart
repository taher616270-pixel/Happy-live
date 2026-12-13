import 'package:general/src/features/agency/agency.dart';
import 'package:general/src/features/agency/data/model/agency_badge_model.dart';
import 'package:general/src/core/index.dart';

class GetAgencyBadgesUc extends UseCaseWithoutParams<List<AgencyBadgeModel>> {
  final AgencyBaseRepository _repo;

  GetAgencyBadgesUc(this._repo);

  @override
  ResultFuture<List<AgencyBadgeModel>> call() => _repo.getAgencyBadges();
}
