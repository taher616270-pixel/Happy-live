
import 'package:general/src/features/chats/chats.dart';


abstract class ChatsRepository {
  ResultFuture<BaseResponse<DeleteChatModel>> deleteChat({required int userId});
}