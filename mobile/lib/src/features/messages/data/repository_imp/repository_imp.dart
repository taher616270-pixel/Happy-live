import 'package:general/src/core/index.dart';
import 'package:general/src/features/messages/messages.dart';

class MessagesRepositoryImp extends BaseMessagesRepository {
  final BaseMessagesRemoteDataSource _repo;

  MessagesRepositoryImp(this._repo);

  @override
  ResultFuture<BaseResponse<String>> sendMessageAll({required pram}) async {
    return execute<BaseResponse<String>>(() => _repo.sendMessageAll(pram));
  }

  @override
  ResultFuture<void> closeChat({required chatId}) async {
    return execute<void>(() => _repo.closeChat(chatId: chatId));
  }

  @override
  ResultFuture<UserStatusEntity> onlineUser({required userId}) async {
    return execute<UserStatusEntity>(() => _repo.onlineUser(userId: userId));
  }
}
