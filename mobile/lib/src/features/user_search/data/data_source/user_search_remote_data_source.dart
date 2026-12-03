import 'package:general/src/core/index.dart';
import 'package:general/src/features/user_search/user_search.dart';

abstract class UserSearchRemoteDataSource {
  Future<BaseResponse<SearchModel>> search(
      String keyWord, String? scope, String? page);
}

class UserSearchRemoteDataSourceImp extends UserSearchRemoteDataSource {
  final DioFactory _dio;

  UserSearchRemoteDataSourceImp(this._dio);

  @override
  Future<BaseResponse<SearchModel>> search(
      String keyWord, String? scope, String? page) async {
    final response = await _dio.get(EndPoints.search(
        keyword: keyWord, scope: scope, page: page ?? ''));

    return BaseResponse<SearchModel>.fromJson(
      response.data,
      fromJsonT: (json) => SearchModel.fromJson(json),
    );
  }
}
