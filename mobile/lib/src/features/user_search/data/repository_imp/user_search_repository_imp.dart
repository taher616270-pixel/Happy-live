import 'package:general/src/core/index.dart';
import 'package:general/src/features/user_search/user_search.dart';

class UserSearchRepositoryImp extends UserSearchRepository {
  final UserSearchRemoteDataSource _remote;

  UserSearchRepositoryImp(this._remote);

  @override
  ResultFuture<BaseResponse<SearchModel>> search(
      String keyWord, String? scope, String? page) {
    return execute<BaseResponse<SearchModel>>(
        () => _remote.search(keyWord, scope, page));
  }
}
