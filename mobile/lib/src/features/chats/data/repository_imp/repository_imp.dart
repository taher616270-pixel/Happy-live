import 'package:general/src/features/chats/chats.dart';
import 'package:general/src/features/chats/domain/repository/chats_repository.dart';
class ChatsRepositoryImp extends ChatsRepository {
  final ChatsRemoteDataSource _repo;

  ChatsRepositoryImp(this._repo);

  @override
  ResultFuture<BaseResponse<DeleteChatModel>> deleteChat({required int userId}) async{
    return execute<BaseResponse<DeleteChatModel>>(() => _repo.deleteChat(userId: userId));
  }

}