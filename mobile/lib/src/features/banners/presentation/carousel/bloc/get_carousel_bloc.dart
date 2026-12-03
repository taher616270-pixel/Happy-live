import 'package:general/src/core/index.dart';
import 'package:general/src/features/banners/data/model/carousel_model.dart';

import 'package:general/src/features/banners/domain/entities/carousel_entity.dart';
import 'package:general/src/features/banners/domain/use_case/get_carousel_uc.dart';
import 'package:general/src/features/banners/banners_params.dart';

part 'package:general/src/features/banners/presentation/carousel/bloc/get_carousel_event.dart';

part 'package:general/src/features/banners/presentation/carousel/bloc/get_carousel_state.dart';

class GetCarouselBloc extends Bloc<GetCarouselEvent, GetCarouselState> {
  final GetCarouselUc getCarouselUc;

  // Pull-to-refresh fires several events at once; these guards stop the burst from turning into duplicate network calls:
  //  - in-flight: a new event while the same place is already fetching is ignored
  //  - TTL: a successful fetch newer than [_refreshTtl] is not re-fetched
  static const Duration _refreshTtl = Duration(seconds: 60);
  final Set<String> _inFlight = {};
  final Map<String, DateTime> _lastSuccessAt = {};

  bool _shouldSkip(String place) {
    if (_inFlight.contains(place)) return true;
    final last = _lastSuccessAt[place];
    return last != null && DateTime.now().difference(last) < _refreshTtl;
  }

  GetCarouselBloc({
    required this.getCarouselUc,
  }) : super(const GetCarouselState()) {
    on<GetStripEvent>(_getStrip);
    on<ChangeStripPage>((event, emit) => emit(state.withPage(event.place, event.index)));
  }

  Future<void> _getStrip(GetStripEvent event, Emitter<GetCarouselState> emit) async {
    final place = event.place;
    if (_shouldSkip(place)) return;
    _inFlight.add(place);
    if (event.isLoading) {
      emit(state.withStrip(place, StripState(state: RequestState.loading, items: state.strip(place).items)));
    }

    final result = await getCarouselUc(StripParams(place: place));
    _inFlight.remove(place);

    result.fold(
      (failure) => emit(state.withStrip(place, StripState(state: handleErrorResponse(failure), items: state.strip(place).items))),
      (success) {
        _lastSuccessAt[place] = DateTime.now();
        final data = success.data;
        emit(state.withStrip(place, StripState(state: handleLoadedResponse<List<CarouselModel>>(data), items: data ?? [])));
      },
    );
  }
}
