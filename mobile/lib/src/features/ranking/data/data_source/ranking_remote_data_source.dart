import 'package:general/src/features/ranking/ranking_end_points.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/ranking/data/model/rank_prizes_model.dart';
import 'package:general/src/features/ranking/data/model/ranking_model.dart';
import 'package:general/src/features/ranking/data/model/top_rank_images_model.dart';
import 'package:general/src/components/ranking_kit/top_parameter.dart';

abstract class BaseRankingRemoteDataSource {
  Future<BaseResponse<RankingModel>> fetchRanking({
    required TopParameter params,
  });

  Future<BaseResponse<TopRankImagesModel>> getTopUserImageRank();

  /// The prizes of a board (`ranking/prizes?board=`). A server without them (404) or an answer that is not theirs is a board with no prize; a failure that
  /// may pass (no network, a timeout, a server error) is null: nothing is known about the board, and the caller asks again.
  Future<RankPrizes?> fetchPrizes(String board);
}

class RankingRemoteDataSourceImp implements BaseRankingRemoteDataSource {
  final DioFactory _dio;

  RankingRemoteDataSourceImp(this._dio);

  Map<String, dynamic> _body(TopParameter params) => {
    'class': params.sendOrReceiver,
    'type': params.date,
    'is_home': params.isHome,
  };

  @override
  Future<BaseResponse<RankingModel>> fetchRanking({
    required TopParameter params,
  }) async {
    final response = await _dio.post(RankingEndPoints.getTopUrl, data: _body(params));
    return BaseResponse<RankingModel>.fromJson(
      response.data,
      fromJsonT: (json) => RankingModel.fromJson(json),
    );
  }

  @override
  Future<RankPrizes?> fetchPrizes(String board) async {
    try {
      final response = await _dio.get(RankingEndPoints.prizes, queryParameters: {'board': board});
      final data = response.data;
      return RankPrizes.fromJson(data is Map ? data['data'] : null);
    } on DioException catch (error, stack) {
      final code = error.response?.statusCode;
      if (code == 404 || code == 405 || code == 410) return RankPrizes.none;
      logSwallowed(error, stack, 'RankingRemoteDataSourceImp.fetchPrizes');
      return null;
    } catch (swallowedError, swallowedStack) {
      logSwallowed(swallowedError, swallowedStack, 'RankingRemoteDataSourceImp.fetchPrizes');
      return null;
    }
  }

  @override
  Future<BaseResponse<TopRankImagesModel>> getTopUserImageRank() async {
    final response = await _dio.get(RankingEndPoints.getTopUserImage);
    return BaseResponse.fromJson(
      response.data,
      fromJsonT: (json) => TopRankImagesModel.fromJson(json),
    );
  }
}
