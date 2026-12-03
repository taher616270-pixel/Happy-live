import 'package:general/src/core/base/feature_module.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/events/data/events_hub_repository.dart';
import 'package:general/src/features/events/events_strings.dart';
import 'package:general/src/features/events/presentation/events_hub.dart';
import 'package:general/src/features/events/presentation/events_hub_body.dart';

/// App-switch slug of the events feature.
const String eventsFeature = 'events';

/// The Events tab of the home strip, after the rooms (10) and the live streams (30): the order of the strip is the order here. Closing `events` on the server removes it.
final HomeTabEntry eventsHomeTab = HomeTabEntry(
  id: 'events',
  order: 40,
  feature: eventsFeature,
  titleKey: EventsStrings.events,
  body: (context, args) => EventsHubBody(args: args, hub: di<EventsHub>()),
  onSelected: () => di<EventsHub>().refresh(),
);

/// The events (slug `events`): the parent the event add-ons (`weekly_star`, `pk_event`, `charge_king`, `event_weekly_cp`) ride on. The events
/// are web pages the server serves (the app opens them in a web view), so the feature has no screen of its own besides the home tab: a list of
/// the cards `GET /api/events` answers (one per kind of event whose add-on is on), each opening its event's page. The add-ons also register
/// the card of their kind on the home carousel (HomeEventCard).
class EventsModule implements FeatureModule {
  @override
  void registerDependencies(GetIt di) {
    di.registerLazySingleton<EventsHubRepository>(() => EventsHubRepositoryImp(di<DioFactory>()));
    di.registerLazySingleton<EventsHub>(() => EventsHub(di<EventsHubRepository>()));
    homeTabs.register(eventsHomeTab);
  }

  @override
  Route<dynamic>? generateRoute(RouteSettings settings) => null;
}
