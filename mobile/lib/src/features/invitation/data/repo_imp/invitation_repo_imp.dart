import 'package:general/src/core/index.dart';
import 'package:general/src/features/invitation/data/data_source/invitation_remote_data_source.dart';
import 'package:general/src/features/invitation/data/model/earn_invite_model.dart';
import 'package:general/src/features/invitation/data/model/invite_user_model.dart';
import 'package:general/src/features/invitation/domain/base_repo/invitation_base_repository.dart';

class InvitationRepositoryImp extends InvitationBaseRepository {
  final InvitationRemoteDataSource remoteDataSource;

  InvitationRepositoryImp({required this.remoteDataSource});

  @override
  ResultFuture<BaseResponse<EarnInviteModel>> getMyEarnInvite() {
    return execute<BaseResponse<EarnInviteModel>>(
        () => remoteDataSource.getMyEarnInvite());
  }

  @override
  ResultFuture<BaseResponse<List<InvitationUsersModel>>> getInviteUserList() {
    return execute<BaseResponse<List<InvitationUsersModel>>>(
        () => remoteDataSource.getInviteUserList());
  }

  @override
  ResultFuture<BaseResponse<String>> explainInvitation() {
    return execute<BaseResponse<String>>(
        () => remoteDataSource.explainInvitation());
  }

  @override
  ResultFuture<BaseResponse<String>> addInvitationCode({required String code}) {
    return execute<BaseResponse<String>>(
        () => remoteDataSource.addInvitationCode(code: code));
  }

  @override
  ResultFuture<BaseResponse<String>> extractInvitationCoins() {
    return execute<BaseResponse<String>>(
        () => remoteDataSource.extractInvitationCoins());
  }
}
