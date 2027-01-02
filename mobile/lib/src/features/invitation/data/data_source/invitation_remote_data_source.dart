import 'package:general/src/features/invitation/invitation_end_points.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/invitation/data/model/earn_invite_model.dart';
import 'package:general/src/features/invitation/data/model/invite_user_model.dart';

abstract class InvitationRemoteDataSource {
  Future<BaseResponse<EarnInviteModel>> getMyEarnInvite();
  Future<BaseResponse<List<InvitationUsersModel>>> getInviteUserList();
  Future<BaseResponse<String>> explainInvitation();
  Future<BaseResponse<String>> addInvitationCode({required String code});
  Future<BaseResponse<String>> extractInvitationCoins();
}

class InvitationRemoteDataSourceImp extends InvitationRemoteDataSource {
  final DioFactory? _injected;

  InvitationRemoteDataSourceImp({DioFactory? dioFactory}) : _injected = dioFactory;

  DioFactory get dioFactory => _injected ?? DioFactory();

  @override
  Future<BaseResponse<EarnInviteModel>> getMyEarnInvite() async {
    final response = await dioFactory.get(InvitationEndPoints.invitationEarn);

    return BaseResponse.fromJson(response.data,
        fromJsonT: (json) => EarnInviteModel.fromMap(json));
  }

  @override
  Future<BaseResponse<List<InvitationUsersModel>>> getInviteUserList() async {
    final response = await dioFactory.get(
      InvitationEndPoints.invitationUsersEarn,
    );
    return BaseResponse.fromJson(
      response.data,
      fromJsonT: (json) => (json as List<dynamic>)
          .map((element) => InvitationUsersModel.fromMap(element))
          .toList(),
    );
  }

  @override
  Future<BaseResponse<String>> explainInvitation() async {
    final response = await dioFactory.get(
      InvitationEndPoints.explainInvitation,
    );

    return BaseResponse.fromJson(response.data);
  }

  @override
  Future<BaseResponse<String>> addInvitationCode({required String code}) async {
    final response = await dioFactory.get(
      InvitationEndPoints.addInvitationCode(code),
    );

    return BaseResponse.fromJson(response.data);
  }

  @override
  Future<BaseResponse<String>> extractInvitationCoins() async {
    final response = await dioFactory.post(
      InvitationEndPoints.invitationExtract,
    );

    return BaseResponse.fromJson(response.data);
  }
}
