import 'package:general/src/features/chats/chats_end_points.dart';
import 'package:general/src/features/chats/chats.dart';

abstract class ChatsRemoteDataSource {
  Future<BaseResponse<DeleteChatModel>> deleteChat({required int userId});
}

class ChatsRemoteDataSourceImp extends ChatsRemoteDataSource {
  final DioFactory _dio;
  ChatsRemoteDataSourceImp(this._dio);

  @override
  Future<BaseResponse<DeleteChatModel>> deleteChat(
      {required int userId}) async {
    final response = await _dio.delete(
      ChatsEndPoints.deleteChat(userId),
    );

    return BaseResponse<DeleteChatModel>.fromJson(
      response.data,
      fromJsonT: (json) => DeleteChatModel.fromJson(response.data),
    );
  }
}
