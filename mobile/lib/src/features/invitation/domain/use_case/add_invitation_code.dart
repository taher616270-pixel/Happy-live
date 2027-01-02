import 'package:general/src/features/invitation/domain/base_repo/invitation_base_repository.dart';
import 'package:general/src/core/index.dart';

class AddInviteCodeUseCase extends UseCaseWithParams<BaseResponse<String>, String> {
  final InvitationBaseRepository baseRepository;
  const AddInviteCodeUseCase({required this.baseRepository});


  @override
  ResultFuture<BaseResponse<String>> call(String code) {
    return baseRepository.addInvitationCode(code: code);
  }
}