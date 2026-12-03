import 'package:general/src/features/gift/data/gift_history_remote.dart';
import 'package:general/src/features/gift/presentation/history/gift_history_bloc.dart';
import 'package:general/src/features/gift/presentation/history/sent_gifts_section.dart';
import 'package:general/src/features/gift/data/gift_supporters_remote.dart';
import 'package:general/src/features/gift/presentation/supporters/supporters_bloc.dart';
import 'package:general/src/features/gift/presentation/supporters/supporters_profile_section.dart';
import 'package:general/src/features/gift/api.dart' show sendGiftAtAnswer;
import 'package:general/src/features/gift/gift_stamp.dart';
import 'package:general/src/features/gift/presentation/messages/gift_card_message.dart';
import 'package:general/src/features/gift/presentation/messages/gift_chat_line_view.dart';
import 'package:flutter/material.dart';
import 'package:get_it/get_it.dart';

import 'package:general/src/core/base/feature_module.dart';
import 'package:general/src/core/base/app_hooks.dart';
import 'package:general/src/core/base/look.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/gift/gift_look.dart';
import 'package:general/src/core/base/payload_keys.dart';
import 'package:general/src/core/realtime/realtime_event_handlers.dart';
import 'package:general/src/features/gift/presentation/controller/gift_controller.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/components/utd_stream/user_entry_effect.dart';
import 'package:general/src/features/gift/presentation/gift_banners.dart';
import 'package:general/src/features/gift/presentation/gift_host.dart';
import 'package:general/src/features/gift/presentation/gift_session_place.dart';
import 'package:general/src/features/gift/presentation/gift_session.dart' show ShowingBannerStat;
import 'package:general/src/features/gift/domain/gift_combo.dart';
import 'package:general/src/features/gift/presentation/gift_surface_impl.dart';
import 'package:general/src/core/network/dio_factory.dart';
import 'package:general/src/features/animated_media/clip_outcome_signal.dart';
import 'package:general/src/features/gift/data/gift_data.dart';
import 'package:general/src/features/gift/data/gift_remote_data_source.dart';
import 'package:general/src/features/gift/data/gift_repository_imp.dart';
import 'package:general/src/features/gift/domain/gift_repository.dart';
import 'package:general/src/features/gift/presentation/alpha_gift_manager/alpha_gift_manager_bloc.dart';
import 'package:general/src/features/gift/presentation/bloc/banners_bloc/banners_bloc.dart';
import 'package:general/src/features/gift/presentation/bloc/fetch_gift_bloc/fetch_gift_bloc.dart';
import 'package:general/src/features/gift/presentation/bloc/fetch_gift_bloc/fetch_gift_events.dart';
import 'package:general/src/features/gift/presentation/bloc/gift_bloc/gift_bloc.dart';
import 'package:general/src/features/gift/presentation/queue/gift_playback_advancer.dart';
import 'package:general/src/features/gift/presentation/queue/gift_queue_manager.dart';
import 'package:general/src/features/gift/presentation/send/gift_send_bloc.dart';

/// Top-level so a container rebuild registers the very same objects again.
final giftNormalBannerSlot = StripRenderer(
  id: 'gift_normal',
  order: 10,
  feature: 'gift',
  gated: false,
  builder: (context, _, __) => GiftBanners.normal(context, GiftHost.openBanner),
);

/// Outside-place realtime copy of the expensive-gift banner. A viewer inside
/// the banner's place already gets the in-place copy, so that one is dropped.
final giftBannerEvent = RealtimeEventHandler(
  id: 'gift_banner',
  feature: 'gift',
  sessionIdOf: (p) => p is Map ? (p['gift'] is Map ? p['gift']['place_id'] : null) : null,
  handle: (p) {
    if (p is! Map || p.isEmpty) return;
    GiftController().enqueueBanner(Map<String, dynamic>.from(p), 'normal');
  },
);

/// Gifts, as one feature.
///
/// The core of the gift system is place-independent: the catalog, the prices
/// and balance, the send state, the animation queue and the sounds work the
/// same whether the gift is going to a place, a place, a moment or a
/// reel. Everything that differs sits behind `GiftTransport`, and each place
/// ships its own implementation of it next to that place's code.
///
/// The lucky gifts add-on (server add-on `lucky`) rides on the gift sheet
/// through [GiftLucky] and on the place through the same slots.
class GiftModule implements FeatureModule, AppConfigAware, LanguageAware {
  @override
  void registerDependencies(GetIt di) {
    giftStamp.announce('gift_time', 'gift');
    di.registerLazySingleton(() => GiftHistoryRemote(di()));
    di.registerFactory(() => GiftHistoryBloc(remote: di()));
    userProfileSections.register(sentGiftsProfileSection);
    di.registerLazySingleton(() => GiftSupportersRemote(di()));
    di.registerFactory(() => GiftSupportersBloc(remote: di()));
    userProfileSections.register(giftSupportersProfileSection);
    GiftSurfaceImpl.register();
    // The looks of the sheet and the button (the ids `slots.theme_looks` of gifts declares); each draws `classic` when none is chosen.
    giftLooks.forEach(lookRegistry.register);
    // The one line the strips share so they never overlap; games ask it through the place.
    Places.register(
      'strip.queue',
      PlaceEntry(id: 'gift', feature: 'gift', data: {
        'enqueue': (Map<String, dynamic> banner, String kind) =>
            GiftController().enqueueBanner(banner, kind),
        'dismiss': () => GiftController().dismissCurrentBanner(),
        'listenable': ShowingBannerStat(),
      }),
    );
    PayloadKeys.listen('gift_combo', GiftCombo.applyFromJson);
    stripRenderers.register(giftNormalBannerSlot);
    Places.register('chat.message_renderers', giftCardRenderer);
    // A place that knows no gift type (the chat) sends through the server's general send by this.
    Places.register('gift.send_at', PlaceEntry(id: 'gift', feature: 'gift', data: {'send': sendGiftAtAnswer}));
    UserEntryEffect.provide(
        (m) => GiftController().userEntro(m, GiftController().userIntroData));
    // How a gift line reads in the reader's language: a chat asks by key (`localize`: String? Function(String wire)).
    Places.register(
        'gift.chat_line', PlaceEntry(id: 'gift', data: {'localize': GiftChatLineView.localized}));
    Places.register('gift.session', giftSessionEntry);
    realtimeEventHandlers.register(giftBannerEvent);
    // The gift calls (catalog, bag, paid sends) and their use cases.
    di.registerLazySingleton<GiftRemoteDataSource>(() => GiftRemoteDataSourceImp(di()));
    di.registerLazySingleton<GiftRepository>(() => GiftRepositoryImp(di()));
    di.registerLazySingleton(() => FetchGiftCategoryUC(di()));
    di.registerLazySingleton(() => FetchGiftsUC(di()));
    di.registerLazySingleton(() => SendGiftUC(di()));

    // Catalog: gift categories, the gifts in each, the bag, search.
    di.registerLazySingleton(() => FetchGiftBloc(di(), di()));

    // Prices and the currently-selected gift.
    di.registerLazySingleton(() => GiftBloc());

    // One send path for every place. Replaced the place `SendGiftBloc`,
    // the place `LiveSendGiftBloc` and the moment's `SendMomentGiftBloc`,
    // which were three copies of the same flow.
    di.registerLazySingleton(() => GiftSendBloc());

    // Playback: the alpha-channel player and the gift/win banner queue.
    di.registerLazySingleton(() => AlphaGiftManagerBloc());
    di.registerLazySingleton<ShowBannersBloc>(() => ShowBannersBloc());

    // The four cache players in core report how a clip ended; this is what
    // turns that into the next gift. Installed eagerly — a lazy singleton
    // would only be built by the first player asking for it, and by then the
    // outcome it was asked about has already happened.
    const advancer = GiftPlaybackAdvancer();
    ClipOutcomeSignal.handler = advancer;

    // Only a gift clip reports back now, so a gift whose player never reports
    // — a wedged native decoder, a player unmounted during the advancer's
    // 3-4 s wait, a gift emitted while the overlay is not in the tree — would
    // hold the queue for good. The queue times its own head out and asks the
    // advancer for the ending the player never gave.
    GiftQueueManager().onHeadStalled = advancer.onHeadStalled;
  }

  @override
  Future<void> onAppConfig(AppConfigSnapshot snapshot) async {
    if (!snapshot.refreshes('gifts')) return;
    // The gift catalog GETs (gifts/v2?type=N, positive types) are served from a
    // 30-min HTTP cache. The panel signal must beat that TTL: drop the cached
    // catalog entries, then re-fetch the category list; per-category gifts are
    // re-fetched on demand and now MISS the cache, hitting the server.
    await DioFactory.invalidateHttpCachePath(RegExp(r'/gifts/v2'));
    GetIt.instance<FetchGiftBloc>().add(const FetchGiftCategoryEvent());
  }

  /// Gift names come from the server per language: a language change asks for
  /// the category list again.
  @override
  Future<void> onLanguageChanged(String languageCode) async {
    GetIt.instance<FetchGiftBloc>().add(const FetchGiftCategoryEvent());
  }

  /// Gifts are a sheet inside another screen, never a route of their own.
  @override
  Route<dynamic>? generateRoute(RouteSettings settings) => null;
}
