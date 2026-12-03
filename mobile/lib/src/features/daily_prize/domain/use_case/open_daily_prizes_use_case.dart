import 'package:general/src/core/index.dart';
import 'package:general/src/features/daily_prize/domain/base_repo/daily_prize_base_repository.dart';

class OpenDailyPrizeUC extends UseCaseWithoutParams<String> {
  final DailyPrizeBaseRepository _repo;

  OpenDailyPrizeUC(this._repo);

  @override
  ResultFuture<String> call() async {
    final result = await _repo.openDailyPrize();
    return result;
  }
}
