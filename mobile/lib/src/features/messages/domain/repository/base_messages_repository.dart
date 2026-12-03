import 'package:general/src/features/messages/message_params.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/messages/messages.dart';

abstract class BaseMessagesRepository {

      ResultFuture<BaseResponse<String>> sendMessageAll(
      {required SendMessageAllPram pram});
  ResultFuture<void> closeChat({required int chatId});
  ResultFuture<UserStatusEntity> onlineUser({required String userId});

}
