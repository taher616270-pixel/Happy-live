import 'package:general/src/features/setting/domain/base_repo/settings_base_repository.dart';
import '../../../../core/index.dart';
import '../../data/model/delete_account_reason_model.dart';

/// The reasons the panel offers on the delete-account screen. Curated server
/// side, so the list changes without shipping a new build.
class DeleteAccountReasonsUc
    extends UseCaseWithoutParams<BaseResponse<List<DeleteAccountReasonModel>>> {
  final SettingsBaseRepository _repository;

  DeleteAccountReasonsUc(this._repository);

  @override
  ResultFuture<BaseResponse<List<DeleteAccountReasonModel>>> call() async {
    return _repository.deleteAccountReasons();
  }
}
