import 'package:equatable/equatable.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:general/src/core/base/handle_return.dart';
import 'package:general/src/core/constants/enums.dart';
import 'package:general/src/features/ranking/data/model/top_rank_images_model.dart';
import 'package:general/src/features/ranking/domain/use_cases/fetch_top_user_image_rank_uc.dart';

part 'fetch_top_ranking_event.dart';
part 'fetch_top_ranking_state.dart';

class FetchTopUserImageBloc
    extends Bloc<FetchTopUserImageEvent, FetchTopRankingState> {
  final FetchTopUserImageRankUc _fetchTopUserImageRankUc;

  // Refresh-burst guards (same pattern as isPaginatingPopular in home_bloc):
  // ignore a new event while a fetch is in flight, and don't re-fetch when the
  // last successful fetch is fresher than [_refreshTtl].
  static const Duration _refreshTtl = Duration(seconds: 60);
  bool _inFlight = false;
  DateTime? _lastSuccessAt;

  FetchTopUserImageBloc(this._fetchTopUserImageRankUc)
      : super(const FetchTopRankingState()) {
    on<FetchTopUserImageEvent>(
      (event, emit) async {
        if (_inFlight) return;
        final last = _lastSuccessAt;
        if (last != null &&
            DateTime.now().difference(last) < _refreshTtl) {
          return;
        }
        _inFlight = true;
        final result = await _fetchTopUserImageRankUc();
        _inFlight = false;
        result.fold(
          (left) =>
              emit(state.copyWith(requestState: handleErrorResponse(left))),
          (right) {
            _lastSuccessAt = DateTime.now();
            emit(
              state.copyWith(
                requestState: handleLoadedResponse<TopRankImagesModel>(right.data),
                rankingEntity: right.data,
              ),
            );
          },
        );
      },
    );
  }
}
