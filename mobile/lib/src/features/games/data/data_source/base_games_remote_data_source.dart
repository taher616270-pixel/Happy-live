import 'package:general/src/features/games/games_end_points.dart';
import 'package:general/src/core/model/user_model.dart';
import 'package:general/src/features/games/games.dart';

abstract class BaseGamesRemoteDataSource {
  Future<BaseResponse<GamesModel>> fetchGames();
  Future<BaseResponse<List<UserModel>>> fetchGamers(String page);
  Future<String> stopGamers();
  Future<String> openGame(int id);
}

class GamesRemoteDataSoursImp implements BaseGamesRemoteDataSource {
  final DioFactory _dio;

  GamesRemoteDataSoursImp(this._dio);

  @override
  Future<BaseResponse<GamesModel>> fetchGames() async {
    final response = await _dio.get('${GamesEndPoints.getAllGamesData}catalogue');

    return BaseResponse<GamesModel>.fromJson(
      response.data,
      fromJsonT: (json) => GamesModel.fromJson(json),
    );
  }

  @override
  Future<BaseResponse<List<UserModel>>> fetchGamers(String page) async {
    final response =
        await _dio.get(GamesEndPoints.usersPlay, queryParameters: {'page': page});
    return BaseResponse<List<UserModel>>.fromJson(
      response.data,
      fromJsonT: (json) =>
          (json as List).map((element) => UserModel.fromJson(element)).toList(),
    );
  }

  @override
  Future<String> stopGamers() async {
    final response = await _dio.get(GamesEndPoints.stopPlay);
    return response.data['message'];
  }

  @override
  Future<String> openGame(int id) async {
    final response = await _dio.post(GamesEndPoints.openGame, data: {'game_id': id});
    return response.data["success"].toString();
  }
}
