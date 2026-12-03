import 'dart:async';
import 'package:general/src/features/banners/presentation/banner/banner_bloc/banner_event.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/banners/data/model/banner_model.dart';
import 'package:general/src/features/banners/domain/use_case/get_banner_usecase.dart';
import 'package:general/src/features/banners/presentation/banner/banner_bloc/banner_state.dart';

class BannerBloc extends Bloc<BaseGetBannerEvents, BannerState> {
  final GetBannerUseCase getBannerUseCase;
  Timer? _timer;

  BannerBloc({
    required this.getBannerUseCase,
  }) : super(const BannerState()) {
    on<StartCountdownEvent>(_onStartCountdown);
    on<OnSkipEvent>(_onSkipEvent);
    on<UpdateCountdownEvent>(_onUpdateCountdown);
    on<GetBannerEvent>((event, emit) async {
      emit(const BannerState().copyWith(requestState: RequestState.loading));
      try {
        final result = await getBannerUseCase();
        result.fold(
          (failure) {
            emit(state.copyWith(
              requestState: handleErrorResponse(failure),
            ));
          },
          (success) {
            emit(state.copyWith(
              requestState: handleLoadedResponse<BannerModel>(success.data),
              bannerEntity: success.data,
            ));
          },
        );
      } finally {
        if (event.done?.isCompleted == false) event.done!.complete();
      }
    });
  }

  Future<void> fetch() {
    final done = Completer<void>();
    add(GetBannerEvent(done: done));
    return done.future;
  }

  void _onStartCountdown(
      StartCountdownEvent event, Emitter<BannerState> emit) {
    int countdown = 5;
    emit(state.copyWith(countdown: countdown));

    _timer?.cancel();
    _timer = Timer.periodic(const Duration(seconds: 1), (timer) {
      if (countdown == 0) {
        _timer?.cancel();
        _timer = null;
        navKey.currentContext?.pushNamedAndRemoveUntil(
          Routes.layout,
        );
      } else {
        countdown--;
        add(UpdateCountdownEvent(countdown));
      }
    });
  }

  void _onSkipEvent(OnSkipEvent event, Emitter<BannerState> emit) {
    if (_timer == null) return;
    _timer?.cancel();
    _timer = null;
    navKey.currentContext?.pushNamedAndRemoveUntil(
      Routes.layout,
    );
  }

  void _onUpdateCountdown(
    UpdateCountdownEvent event,
    Emitter<BannerState> emit,
  ) {
    emit(state.copyWith(countdown: event.countdown));
  }

  @override
  Future<void> close() {
    _timer?.cancel();
    return super.close();
  }
}

