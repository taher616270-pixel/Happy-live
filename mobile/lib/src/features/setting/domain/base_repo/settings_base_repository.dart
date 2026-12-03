import '../../data/model/delete_account_reason_model.dart';
import 'package:general/src/core/base/base_repository.dart';

import '../../../../core/base/base_response.dart';

abstract class SettingsBaseRepository {
  ResultFuture<BaseResponse<String>> logOut({String? token});
  ResultFuture<String> deleteAccount({int? reasonId, String? note});
  ResultFuture<BaseResponse<List<DeleteAccountReasonModel>>> deleteAccountReasons();
}
