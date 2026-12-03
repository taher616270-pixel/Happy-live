import 'package:general/src/core/utils/app_lifecycle_signal.dart';
import 'package:general/src/features/gift/presentation/alpha_gift_manager/alpha_gift_manager_event.dart';
import 'package:general/src/features/gift/presentation/alpha_gift_manager/alpha_gift_manager_state.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_bloc/flutter_bloc.dart';


class AlphaGiftManagerBloc extends Bloc<AlphaGiftManagerEvent, AlphaGiftManagerState> {
  AlphaGiftManagerBloc() : super(AlphaGiftManagerInitial()) {
    // Ends its own alpha playback on background. Reached through `di<...>()`
    // from an app-wide observer, this bloc was being BUILT by the very call
    // meant to stop it — for users who had never played an alpha gift.
    AppLifecycleSignal.state.addListener(_onLifecycleState);

    on<ShowAlphaGift>((event, emit) {
      emit(AlphaGiftManagerShowGift(giftPath: event.imgFile,isFamousGift: event.isFamousGift??false, isIntro: event.isIntro??false));
    });

    on<EndAlphaGift>((event, emit) {
      emit(AlphaGiftManagerEndGift());
    });
  }

  /// Only `paused`: `inactive` covers a control-centre swipe or the app
  /// switcher, and killing a running alpha gift for that would lose it.
  void _onLifecycleState() {
    if (AppLifecycleSignal.state.value != AppLifecycleState.paused) return;
    if (isClosed) return;
    add(const EndAlphaGift());
  }

  @override
  Future<void> close() {
    AppLifecycleSignal.state.removeListener(_onLifecycleState);
    return super.close();
  }
}
