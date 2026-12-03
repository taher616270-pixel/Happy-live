import 'package:general/src/core/index.dart';
import 'package:general/src/features/daily_prize/data/data_source/daily_prize_remote_data_source.dart';
import 'package:general/src/features/daily_prize/data/model/daily_prize_model.dart';
import 'package:general/src/features/daily_prize/domain/base_repo/daily_prize_base_repository.dart';

class DailyPrizeRepositoryImp extends DailyPrizeBaseRepository {
  final DailyPrizeRemoteDataSource remoteDataSource;

  DailyPrizeRepositoryImp({required this.remoteDataSource});

  @override
  ResultFuture<BaseResponse<DailyPrizesModel>> fetchDailyPrizes() async {
    return await execute<BaseResponse<DailyPrizesModel>>(
        () => remoteDataSource.fetchDailyPrizes());
  }

  @override
  ResultFuture<String> openDailyPrize() async {
    return await execute<String>(() => remoteDataSource.openDailyPrize());
  }
}
