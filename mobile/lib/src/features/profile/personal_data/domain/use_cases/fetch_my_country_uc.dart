import 'package:general/src/core/index.dart';
import 'package:general/src/features/profile/personal_data/domain/country_repository.dart';
import 'package:general/src/features/profile/personal_data/data/model/my_country_model.dart';

/// Reads the user's country; [region] is the device's region (ISO-2) and only
/// feeds the suggestion.
class FetchMyCountryUc
    extends UseCaseWithParams<BaseResponse<MyCountryModel>, String?> {
  final UserCountryRepository _repo;

  const FetchMyCountryUc(this._repo);

  @override
  ResultFuture<BaseResponse<MyCountryModel>> call(String? region) =>
      _repo.fetchMyCountry(region);
}
