import 'package:general/src/features/invitation/data/model/invite_user_model.dart';
import 'package:general/src/features/invitation/domain/base_repo/invitation_base_repository.dart';

import 'package:general/src/core/index.dart';

class GetInviteUserUseCase extends UseCaseWithoutParams<BaseResponse<List<InvitationUsersModel>>> {
  final InvitationBaseRepository baseRepository;

  const GetInviteUserUseCase({required this.baseRepository});

  @override
  ResultFuture<BaseResponse<List<InvitationUsersModel>>> call() {
    return baseRepository.getInviteUserList();
  }
}