import 'package:general/src/features/profile/social/social_end_points.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/model/user_model.dart';
import 'package:general/src/features/profile/social/domain/fff_parameter.dart';

abstract class SocialRemoteDataSource {
  Future<BaseResponse<List<UserModel>>> getFriendsOrFollowers(
      FFFParameter fffParameter);

  Future<BaseResponse<String>> follow({required String userId});

  Future<BaseResponse<String>> unFollow({required String userId});

  /// Blocks [userId]; the answer is what the server said.
  Future<String> block({required String userId});

  Future<String> unblock({required String userId});

  Future<List<UserModel>> blocked();

  /// Whether a block stands between me and [userId], in either direction.
  Future<bool> isBlocked({required String userId});

  Future<BaseResponse<List<UserModel>>> getVisitors({FFFParameter? page});
}

class SocialRemoteDataSourceImp extends SocialRemoteDataSource {
  final DioFactory? dioFactory;

  SocialRemoteDataSourceImp({this.dioFactory});

  @override
  Future<BaseResponse<List<UserModel>>> getFriendsOrFollowers(
      FFFParameter fffParameter) async {
    final response = await dioFactory!.get(
      SocialEndPoints.relations,
      queryParameters: {
        if (fffParameter.page != null) 'keywords': fffParameter.keyWord ?? '',
        'type': fffParameter.type,
        if (fffParameter.page != null) 'page': fffParameter.page,
        if (fffParameter.refresh) 'refresh': 1,
      },
    );
    return BaseResponse.fromJson(
      response.data,
      fromJsonT: (json) =>
          (json as List).map((element) => UserModel.fromJson(element)).toList(),
    );
  }

  @override
  Future<BaseResponse<String>> follow({required String userId}) async {
    final response = await dioFactory!.post(
      SocialEndPoints.follow,
      data: {'user_id': userId},
    );
    return BaseResponse.fromJson(response.data,
        fromJsonT: (json) => response.data['message'] ?? "");
  }

  @override
  Future<BaseResponse<String>> unFollow({required String userId}) async {
    final response = await dioFactory!.post(
      SocialEndPoints.unFollow,
      data: {'user_id': userId},
    );
    return BaseResponse.fromJson(response.data,
        fromJsonT: (json) => response.data['message']);
  }

  @override
  Future<String> block({required String userId}) async {
    final response = await dioFactory!.post(
      SocialEndPoints.block,
      data: {'user_id': userId},
    );
    return '${response.data['message'] ?? ''}';
  }

  @override
  Future<String> unblock({required String userId}) async {
    final response = await dioFactory!.post(
      SocialEndPoints.unblock,
      data: {'user_id': userId},
    );
    return '${response.data['message'] ?? ''}';
  }

  @override
  Future<List<UserModel>> blocked() async {
    final response = await dioFactory!.get(SocialEndPoints.blocked);
    final data = response.data['data'];
    return data is List ? [for (final e in data) UserModel.fromJson(e)] : <UserModel>[];
  }

  @override
  Future<bool> isBlocked({required String userId}) async {
    final response = await dioFactory!.get(SocialEndPoints.blockedCheck(userId));
    return response.data['data']?['is_blocked'] == true;
  }

  @override
  Future<BaseResponse<List<UserModel>>> getVisitors(
      {FFFParameter? page}) async {
    final response = await dioFactory!.get(
      SocialEndPoints.getVisitors,
      queryParameters: {
        'keywords': page?.keyWord ?? '',
        if (page?.page != null) 'page': page?.page,
        if (page?.refresh ?? false) 'refresh': 1,
      },
    );
    return BaseResponse.fromJson(
      response.data,
      fromJsonT: (json) => (json as List<dynamic>)
          .map((element) => UserModel.fromJson(element))
          .toList(),
    );
  }
}
