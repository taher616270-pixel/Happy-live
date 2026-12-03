import 'package:general/src/features/gift/gift_types.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/utils/app_lifecycle_signal.dart';
import 'package:general/src/features/gift/presentation/queue/gift_queue_manager.dart';

part 'gift_event.dart';
part 'gift_state.dart';

class GiftBloc extends Bloc<GiftEvent, GiftState> {
  GiftBloc() : super(const GiftState()) {
    // The bloc drops its own overlay when the app is backgrounded, instead of
    // an app-wide observer reaching in through `di<GiftBloc>()` — which BUILT
    // this bloc (and the rest of the gift graph) for every user who never
    // opened a place and merely pressed home.
    AppLifecycleSignal.state.addListener(_onLifecycleState);
    on<ShowGiftsEvent>(
      (event, emit) {
        emit(
          state.copyWith(
            gift: event.pathGift,
            isFamousGift: event.isFamousGift ?? false,
            isShowGift: event.isShowGift,
            giftType: event.giftType,
            isShowIntroFullScreen: event.isShowIntroFullScreen ?? true,
          ),
        );

        // If this is showing a gift (not hiding), update showTime for the first gift in queue
        if (event.isShowGift && event.pathGift.isNotEmpty) {
          GiftQueueManager().updateFirstShowTime();
        }
      },
    );

    on<ShowBannerEvent>((event, emit) {
      emit(
        state.copyWith(
          showAnnouncement: event.show,
          bannerData: state.bannerData,
        ),
      );
    });

    on<UpdatePlaceGiftsPriceEvent>((event, emit) {
      emit(state.copyWith(price: event.price));
    });

    on<SetVideoVisibilityEvent>((event, emit) {
      emit(state.copyWith(isVisible: event.isVisible));
    });

    on<ChangeGiftDataEvent>(
      (event, emit) {
        emit(
          state.copyWith(
            giftId: event.giftId ?? state.giftId,
            giftPrice: event.giftPrice ?? state.giftPrice,
            numOfGift: event.numOfGift ?? state.numOfGift,
            selectedCategoryId: event.categoryId ?? state.selectedCategoryId,
          ),
        );
      },
    );

    on<SetGiftDownloadingEvent>(
      (event, emit) {
        emit(state.copyWith(isDownloadingGift: event.isDownloading));
      },
    );

    // Single emission that replaces separate UpdatePlaceGiftsPriceEvent +
    // ShowGiftsEvent + ShowBannerEvent fired per gift.
    on<ShowGiftCompositeEvent>(
      (event, emit) {
        emit(
          state.copyWith(
            price: event.price.isNotEmpty ? event.price : state.price,
            gift: event.pathGift,
            isShowGift: true,
            isFamousGift: event.isFamousGift,
            giftType: event.giftType,
            isShowIntroFullScreen: event.isShowIntroFullScreen,
            showAnnouncement: event.showAnnouncement,
          ),
        );
        GiftQueueManager().updateFirstShowTime();
      },
    );
  }

  /// Only `paused` — `inactive` is raised for a control-centre swipe or the app
  /// switcher, and hiding a gift mid-animation for that would lose it.
  void _onLifecycleState() {
    if (AppLifecycleSignal.state.value != AppLifecycleState.paused) return;
    if (isClosed) return;
    add(const ShowBannerEvent(show: false));
    add(
      const ShowGiftsEvent(
        isShowGift: false,
        pathGift: '',
        giftType: ShowGiftType.svga,
      ),
    );
  }

  @override
  Future<void> close() {
    AppLifecycleSignal.state.removeListener(_onLifecycleState);
    return super.close();
  }
}
