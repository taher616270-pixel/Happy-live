import 'package:general/src/core/base/base_repository.dart';
import 'package:general/src/core/base/base_use_case.dart';
import 'package:general/src/features/wallet/data/model/my_store_model.dart';
import 'package:general/src/features/wallet/domain/base_repo/wallet_base_repository.dart';

class MyStoreUseCase extends UseCaseWithoutParams<MyStoreModel> {
  final WalletBaseRepository repository;

  const MyStoreUseCase({required this.repository});

  @override
  ResultFuture<MyStoreModel> call() => repository.myStore();
}
