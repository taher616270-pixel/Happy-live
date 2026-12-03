import 'package:general/src/core/index.dart';
import 'package:general/src/features/daily_prize/data/model/daily_prize_model.dart';
import 'package:general/src/features/daily_prize/domain/base_repo/daily_prize_base_repository.dart';

class DailyPrizesUseCase
    extends UseCaseWithoutParams<BaseResponse<DailyPrizesModel>> {
  final DailyPrizeBaseRepository _repo;

  DailyPrizesUseCase(this._repo);

  @override
  ResultFuture<BaseResponse<DailyPrizesModel>> call() async {
    final result = await _repo.fetchDailyPrizes();
    return result;
  }
}
