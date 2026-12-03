import 'package:general/src/features/profile/personal_data/data/model/country_model.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/profile/personal_data/data/model/my_country_model.dart';
import 'package:general/src/features/profile/personal_data/data/country_remote_data_source.dart';
import 'package:general/src/features/profile/personal_data/domain/country_repository.dart';

class UserCountryRepositoryImp extends UserCountryRepository {
  final BaseUserCountryRemoteDataSource _remote;

  UserCountryRepositoryImp(this._remote);

  @override
  ResultFuture<BaseResponse<List<CountryModel>>> fetchCountries() {
    return execute<BaseResponse<List<CountryModel>>>(
      () => _remote.fetchCountries(),
    );
  }

  @override
  ResultFuture<BaseResponse<MyCountryModel>> fetchMyCountry(String? region) {
    return execute<BaseResponse<MyCountryModel>>(
      () => _remote.fetchMyCountry(region),
    );
  }

  @override
  ResultFuture<BaseResponse<MyCountryModel>> setMyCountry(int countryId) {
    return execute<BaseResponse<MyCountryModel>>(
      () => _remote.setMyCountry(countryId),
    );
  }
}
