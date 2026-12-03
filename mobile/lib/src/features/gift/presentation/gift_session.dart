import 'package:general/src/features/gift/gift_types.dart';
import 'dart:async';

import 'package:general/src/core/index.dart';
import 'package:general/src/features/gift/domain/gift_self_heal.dart';
import 'package:general/src/features/gift/presentation/bloc/banners_bloc/banners_bloc.dart';
import 'package:general/src/features/gift/presentation/send/gift_send_bloc.dart';
import 'package:general/src/features/gift/presentation/gift.dart';
import 'package:general/src/features/gift/presentation/controller/gift_controller.dart';

/// The gift side of a live session a place hosts (a screen that stays open while gifts come and go):
/// starting it, leaving it, closing its screen, minimizing it and tearing it down. The host of the
/// session calls these at the right moment; nothing here knows what the host is.

/// The running gift total shown by a host in its header. Unknown is `0`, never a differently-spelled
/// zero: one numeric formatter for every device (AppNum.adaptive): small totals in full, big ones as K/M/B.
String giftTotalText(Object? price) {
  num? parse(Object? value) {
    if (value is num) return value;
    final v = (value?.toString() ?? '').trim();
    if (v.isEmpty || v.toLowerCase() == 'null') return null;
    return num.tryParse(v);
  }

  return AppNum.adaptive(parse(price) ?? 0);
}

class GiftTotalText extends StatelessWidget {
  const GiftTotalText({super.key, this.style});

  final TextStyle? style;

  @override
  Widget build(BuildContext context) {
    return BlocSelector<GiftBloc, GiftState, String>(
      bloc: di<GiftBloc>(),
      selector: (state) => state.price,
      builder: (context, price) => Text(' ${giftTotalText(price)}', style: style),
    );
  }
}

/// The banner on screen, for the hosts that draw their own kind of banner (a game banner):
/// follows the banner state while somebody listens and lets go of it when nobody does.
class ShowingBannerStat extends ChangeNotifier
    implements ValueListenable<Map<String, dynamic>?> {
  StreamSubscription<Map<String, dynamic>?>? _sub;

  /// True while it follows the banner state (somebody listens).
  bool get following => _sub != null;

  @override
  Map<String, dynamic>? get value => di<ShowBannersBloc>().state.bannerData;

  @override
  void addListener(VoidCallback listener) {
    super.addListener(listener);
    _sub ??= di<ShowBannersBloc>()
        .stream
        .map((s) => s.bannerData)
        .distinct()
        .listen((_) => notifyListeners());
  }

  @override
  void removeListener(VoidCallback listener) {
    super.removeListener(listener);
    if (!hasListeners) {
      _sub?.cancel();
      _sub = null;
    }
  }
}

/// The running gift total as a raw number for whoever shows it (a rank widget):
/// follows the gift state while somebody listens and lets go of it when nobody does.
/// The reader formats it ([giftTotalText]).
class GiftTotalStat extends ChangeNotifier implements ValueListenable<String?> {
  StreamSubscription<String>? _sub;

  /// True while it follows the gift state (somebody listens).
  bool get following => _sub != null;

  @override
  String? get value => di<GiftBloc>().state.price;

  @override
  void addListener(VoidCallback listener) {
    super.addListener(listener);
    _sub ??= di<GiftBloc>()
        .stream
        .map((s) => s.price)
        .distinct()
        .listen((_) => notifyListeners());
  }

  @override
  void removeListener(VoidCallback listener) {
    super.removeListener(listener);
    if (!hasListeners) {
      _sub?.cancel();
      _sub = null;
    }
  }
}

/// Leaving the session (the synchronous, before-anything-else part of the exit):
/// queued gifts are dropped and the self-heal memory is forgotten. The lucky
/// gifts add-on ends its own session through its own listener.
void leaveGiftSession() {
  resetGiftSessionState();
}

/// The session SCREEN goes away (left, switched to another one, minimized): only
/// what the screen itself showed is dropped. Deliberately narrower than
/// [leaveGiftSession], because a switch builds the new screen before the old
/// one is disposed and must not lose the new session's queue or sound.
void closeGiftSessionScreen() {
  di<GiftBloc>().add(
    const ShowGiftsEvent(
      pathGift: '',
      isShowGift: false,
      giftType: ShowGiftType.svga,
    ),
  );
  di<GiftBloc>().add(const SetVideoVisibilityEvent(isVisible: false));
}

/// The session is minimized to the floating window and stays alive: the gift
/// effects on screen stop and the queued ones are dropped, so the hidden
/// session does not keep replaying them.
void minimizeGiftSession() {
  di<GiftBloc>().add(
    const ShowGiftsEvent(
      isShowGift: false,
      pathGift: '',
      giftType: ShowGiftType.svga,
    ),
  );
  di<AlphaGiftManagerBloc>().add(const EndAlphaGift());
  GiftController().normalGiftsToShow.clear();
}

/// Lets go of the session's gift animations, queued gifts and the self-heal
/// memory when it is left or torn down.
void resetGiftSessionState() {
  GiftSelfHeal.instance.reset();
  di<GiftBloc>().add(const SetVideoVisibilityEvent(isVisible: false));
  di<GiftBloc>().add(const ShowBannerEvent(show: false));
  di<AlphaGiftManagerBloc>().add(const EndAlphaGift());
  di<GiftBloc>().add(const ShowGiftsEvent(
    pathGift: '',
    isShowGift: false,
    giftType: ShowGiftType.svga,
  ));
  GiftController().normalGiftsToShow.clear();
}

/// The session is torn down (the deferred cleanup): everything of the gift sheet
/// is let go, and the per-session blocs start fresh the next time it needs
/// them. The events go out before the singletons are reset, as the host's own
/// cleanup did.
void tearDownGiftSession() {
  resetGiftSessionState();
  GiftUser.clearAll();
  GiftController().userIntroData = {
    'user_name_intro': '',
    'user_image_intro': '',
    'user_vip_intro': '',
    'wappelImage': '',
    'wappelType': '',
    'wappelKeyName': {},
  };
  GiftController().resetBannerQueue();

  di.resetLazySingleton<GiftSendBloc>();
  di.resetLazySingleton<FetchGiftBloc>();
  di.resetLazySingleton<AlphaGiftManagerBloc>();
}

/// Starting the session: the queue is emptied and the running total starts from
/// [price] (what the host handed over). No price, the total is not touched.
void startGiftSession(Object? price) {
  GiftController().normalGiftsToShow.clear();
  if (price == null) return;
  di<GiftBloc>().add(UpdatePlaceGiftsPriceEvent(price: '$price'));
}
