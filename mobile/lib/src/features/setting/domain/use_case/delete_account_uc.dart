import 'package:general/src/features/setting/domain/base_repo/settings_base_repository.dart';
import '../../../../core/index.dart';

/// Deletes the signed-in account, carrying the reason the user picked.
///
/// [Params] is nullable rather than required: the picker is only shown when the
/// panel has reasons configured, and a deployment with an empty list must still
/// be able to delete.
class DeleteAccountUc extends UseCaseWithParams<String, int?> {
  final SettingsBaseRepository _repository;

  DeleteAccountUc(this._repository);

  @override
  ResultFuture<String> call(int? reasonId) async {
    return _repository.deleteAccount(reasonId: reasonId);
  }
}
