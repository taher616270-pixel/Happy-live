import 'package:general/src/features/user_search/domain/search_parameter.dart';
import 'package:general/src/core/base/base_repository.dart';
import '../../../../core/base/base_response.dart';
import '../../../../core/base/base_use_case.dart';
import '../../user_search.dart';

class SearchUseCase extends UseCaseWithParams<BaseResponse<SearchModel>,SearchParameter> {
  final UserSearchRepository _repo;
  SearchUseCase(this._repo);
  @override
  ResultFuture <BaseResponse<SearchModel>> call(params) async {
    return await _repo.search(params.keyWord,params.scope,params.page);
  }
}
