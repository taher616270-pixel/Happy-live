import 'package:general/src/core/index.dart';
import 'package:general/src/features/daily_prize/data/model/daily_prize_model.dart';

/// The two endpoints of the check-in; the base's EndPoints no longer names them.
const String _currentDayPrize = '${EndPoints.baseURL}/current-day';
const String _receiveDailyPrize = '${EndPoints.baseURL}/receive-daily-prize';

abstract class DailyPrizeRemoteDataSource {
  Future<BaseResponse<DailyPrizesModel>> fetchDailyPrizes();

  Future<String> openDailyPrize();
}

class DailyPrizeRemoteDataSourceImp extends DailyPrizeRemoteDataSource {
  final DioFactory _dio;

  DailyPrizeRemoteDataSourceImp(this._dio);

  @override
  Future<BaseResponse<DailyPrizesModel>> fetchDailyPrizes() async {
    final response = await _dio.get(
      _currentDayPrize,
    );

    DailyPrizesModel dailyPrizes =
        DailyPrizesModel.fromJson(response.data['data']);
    return BaseResponse.fromJson(response.data,
        fromJsonT: (json) => dailyPrizes);
  }

  @override
  Future<String> openDailyPrize() async {
    final response = await _dio.post(_receiveDailyPrize);

    return response.data['message'];
  }
}
