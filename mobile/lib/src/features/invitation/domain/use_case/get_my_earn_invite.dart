import 'package:general/src/features/invitation/data/model/earn_invite_model.dart';
import 'package:general/src/features/invitation/domain/base_repo/invitation_base_repository.dart';
import 'package:general/src/core/index.dart';

class GetMyEarnInviteUseCase extends UseCaseWithoutParams<BaseResponse<EarnInviteModel>> {
  final InvitationBaseRepository baseRepository;

  const GetMyEarnInviteUseCase({required this.baseRepository});

  @override
  ResultFuture<BaseResponse<EarnInviteModel>> call() {
    return baseRepository.getMyEarnInvite();
  }
}