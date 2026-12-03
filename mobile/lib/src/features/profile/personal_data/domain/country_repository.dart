import 'package:general/src/features/profile/personal_data/data/model/country_model.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/profile/personal_data/data/model/my_country_model.dart';

abstract class UserCountryRepository {
  ResultFuture<BaseResponse<List<CountryModel>>> fetchCountries();
  ResultFuture<BaseResponse<MyCountryModel>> fetchMyCountry(String? region);
  ResultFuture<BaseResponse<MyCountryModel>> setMyCountry(int countryId);
}
