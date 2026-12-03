import 'package:general/src/features/profile/personal_data/data/model/country_model.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/profile/personal_data/domain/country_repository.dart';

class FetchCountriesUc extends UseCaseWithoutParams<BaseResponse<List<CountryModel>>> {
  final UserCountryRepository _repo;

  const FetchCountriesUc(this._repo);

  @override
  ResultFuture<BaseResponse<List<CountryModel>>> call() async {
    return await _repo.fetchCountries();
  }
}
