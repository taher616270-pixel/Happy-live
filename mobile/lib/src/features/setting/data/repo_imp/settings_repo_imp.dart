import '../model/delete_account_reason_model.dart';
import 'package:general/src/core/base/base_repository.dart';
import 'package:general/src/core/base/base_response.dart';
import 'package:general/src/features/setting/domain/base_repo/settings_base_repository.dart';

import '../data_source/remote_data_source.dart';

class SettingsRepositoryImp extends SettingsBaseRepository {
  final BaseRemoteDataSource baseRemoteDataSource;

  SettingsRepositoryImp({required this.baseRemoteDataSource});

  @override
  ResultFuture<String> deleteAccount({int? reasonId, String? note}) {
    return execute<String>(
        () => baseRemoteDataSource.deleteAccount(reasonId: reasonId, note: note));
  }

  @override
  ResultFuture<BaseResponse<List<DeleteAccountReasonModel>>> deleteAccountReasons() {
    return execute<BaseResponse<List<DeleteAccountReasonModel>>>(
        () => baseRemoteDataSource.deleteAccountReasons());
  }

  @override
  ResultFuture<BaseResponse<String>> logOut({String? token}) {
    return execute<BaseResponse<String>>(() => baseRemoteDataSource.logOut(token: token));
  }

}
