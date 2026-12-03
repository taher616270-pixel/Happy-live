import 'package:general/src/core/index.dart';
import 'package:general/src/features/profile/personal_data/domain/country_repository.dart';
import 'package:general/src/features/profile/personal_data/data/model/my_country_model.dart';

class SetMyCountryUc
    extends UseCaseWithParams<BaseResponse<MyCountryModel>, int> {
  final UserCountryRepository _repo;

  const SetMyCountryUc(this._repo);

  @override
  ResultFuture<BaseResponse<MyCountryModel>> call(int countryId) =>
      _repo.setMyCountry(countryId);
}
