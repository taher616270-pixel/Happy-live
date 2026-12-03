import 'package:general/src/features/profile/personal_data/data/model/country_model.dart';
import 'package:general/src/features/profile/personal_data/data/country_endpoints.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/profile/personal_data/data/model/my_country_model.dart';

abstract class BaseUserCountryRemoteDataSource {
  Future<BaseResponse<List<CountryModel>>> fetchCountries();

  Future<BaseResponse<MyCountryModel>> fetchMyCountry(String? region);

  Future<BaseResponse<MyCountryModel>> setMyCountry(int countryId);

}

class UserCountryRemoteDataSource extends BaseUserCountryRemoteDataSource {
  final DioFactory dio;

  UserCountryRemoteDataSource({required this.dio});

  @override
  Future<BaseResponse<List<CountryModel>>> fetchCountries() async {
    Response response = await dio.get(
      UserCountryEndPoints.countries,
      cacheDuration: const Duration(hours: 24),
    );
    // The catalog endpoint answers the bare list; the envelope form is read too.
    final raw = response.data;
    return BaseResponse<List<CountryModel>>.fromJson(
      raw is List ? {'success': true, 'message': '', 'data': raw} : raw,
      fromJsonT: (json) => (json as List<dynamic>)
          .map((element) => CountryModel.fromJson(element))
          .where((c) => !isExcludedRegion(iso: c.iso, name: c.name, nameEn: c.nameEn, phoneCode: c.phoneCode))
          .toList(),
    );
  }

  @override
  Future<BaseResponse<MyCountryModel>> fetchMyCountry(String? region) async {
    final response = await dio.get(
      UserCountryEndPoints.myCountry,
      queryParameters: {
        if (region != null && region.isNotEmpty) 'region': region,
      },
    );
    return BaseResponse<MyCountryModel>.fromJson(
      response.data,
      fromJsonT: (json) =>
          MyCountryModel.fromJson(json as Map<String, dynamic>),
    );
  }

  @override
  Future<BaseResponse<MyCountryModel>> setMyCountry(int countryId) async {
    final response = await dio.put(
      UserCountryEndPoints.myCountry,
      data: {'country_id': countryId},
    );
    return BaseResponse<MyCountryModel>.fromJson(
      response.data,
      fromJsonT: (json) =>
          MyCountryModel.fromJson(json as Map<String, dynamic>),
    );
  }
}
