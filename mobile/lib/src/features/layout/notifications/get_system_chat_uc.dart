import 'package:general/src/core/index.dart';
import 'package:general/src/features/layout/notifications/notifications_data.dart';
import 'package:general/src/features/layout/notifications/system_chat_model.dart';
import 'package:general/src/features/layout/notifications/system_official_param.dart';

class GetSystemChatUC extends UseCaseWithParams<
    BaseResponse<List<SystemAndOfficialMessagesModel>>,SystemOfficialParam > {
  final NotificationsRepository _repo;

  const GetSystemChatUC(this._repo);

  @override
  ResultFuture<BaseResponse<List<SystemAndOfficialMessagesModel>>>
      call(SystemOfficialParam params) async {
    final result = await _repo.getSystemMessage(params);
    return result;
  }
}
