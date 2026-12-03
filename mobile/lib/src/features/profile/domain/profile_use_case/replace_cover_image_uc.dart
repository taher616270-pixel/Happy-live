import 'package:general/src/core/index.dart';
import 'package:general/src/features/profile/domain/entities/profile_params.dart';
import 'package:general/src/features/profile/domain/profile_base_repository/profile_base_repository.dart';

class ReplaceCoverImageUseCase extends UseCaseWithParams<BaseResponse<String>, ReplaceCoverImageParametersUC> {
  final ProfileBaseRepository repo;

  const ReplaceCoverImageUseCase({required this.repo});

  @override
  ResultFuture<BaseResponse<String>> call(params) => repo.replaceCoverImage(params: params);
}
