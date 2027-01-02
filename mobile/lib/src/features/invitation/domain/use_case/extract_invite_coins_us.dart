import 'package:general/src/features/invitation/domain/base_repo/invitation_base_repository.dart';
import 'package:general/src/core/index.dart';

class ExtractInviteCoinsUseCase
    extends UseCaseWithoutParams<BaseResponse<String>> {
  final InvitationBaseRepository baseRepository;
  const ExtractInviteCoinsUseCase({required this.baseRepository});

  @override
  ResultFuture<BaseResponse<String>> call() {
    return baseRepository.extractInvitationCoins();
  }
}
