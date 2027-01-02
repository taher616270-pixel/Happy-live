import 'package:general/src/core/index.dart';
import 'package:general/src/features/invitation/data/model/earn_invite_model.dart';
import 'package:general/src/features/invitation/data/model/invite_user_model.dart';

abstract class InvitationBaseRepository {
  ResultFuture<BaseResponse<EarnInviteModel>> getMyEarnInvite();

  ResultFuture<BaseResponse<List<InvitationUsersModel>>> getInviteUserList();

  ResultFuture<BaseResponse<String>> explainInvitation();
  ResultFuture<BaseResponse<String>> addInvitationCode({required String code});
  ResultFuture<BaseResponse<String>> extractInvitationCoins();
}
