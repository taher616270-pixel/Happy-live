import 'package:general/src/core/index.dart';
import 'package:general/src/features/daily_prize/data/model/daily_prize_model.dart';

abstract class DailyPrizeBaseRepository {
  ResultFuture<BaseResponse<DailyPrizesModel>> fetchDailyPrizes();

  ResultFuture<String> openDailyPrize();
}
