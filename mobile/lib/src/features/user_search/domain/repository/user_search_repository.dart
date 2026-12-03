import 'package:general/src/core/index.dart';
import 'package:general/src/features/user_search/user_search.dart';

abstract class UserSearchRepository {
  ResultFuture<BaseResponse<SearchModel>> search(
    String keyWord,
    String? scope,
    String? page,
  );
}
