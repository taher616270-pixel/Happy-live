import 'package:general/src/core/index.dart';
import 'package:general/src/features/events/data/event_hub_item.dart';
import 'package:general/src/features/events/events_strings.dart';

/// The line under a card's chip: "Ends in 6 days 19 hours". Two units at most, in the reader's
/// language (Arabic counts in four shapes, so it picks its own key). [state] is the state at [now] (the one the card is drawn with).
String eventCountdown(EventHubItem item, EventHubState state, DateTime now, {required String locale}) {
  final Duration gap = switch (state) {
    EventHubState.live => item.endsAt.difference(now),
    EventHubState.upcoming => item.startsAt.difference(now),
    EventHubState.ended => now.difference(item.endsAt),
  };
  final time = _span(gap, locale);
  return switch (state) {
    EventHubState.live => EventsStrings.endsIn.tr(namedArgs: {'time': time}),
    EventHubState.upcoming => EventsStrings.startsIn.tr(namedArgs: {'time': time}),
    EventHubState.ended => EventsStrings.endedAgo.tr(namedArgs: {'time': time}),
  };
}

String _span(Duration gap, String locale) {
  final d = gap.inDays;
  final h = gap.inHours % 24;
  final m = gap.inMinutes % 60;
  final String first;
  final String? second;
  if (d > 0) {
    first = _count(d, locale, EventsStrings.dayOne, EventsStrings.dayTwo, EventsStrings.days, EventsStrings.daysMany);
    second = h > 0 ? _count(h, locale, EventsStrings.hourOne, EventsStrings.hourTwo, EventsStrings.hours, EventsStrings.hoursMany) : null;
  } else if (h > 0) {
    first = _count(h, locale, EventsStrings.hourOne, EventsStrings.hourTwo, EventsStrings.hours, EventsStrings.hoursMany);
    second = m > 0 ? _count(m, locale, EventsStrings.minuteOne, EventsStrings.minuteTwo, EventsStrings.minutes, EventsStrings.minutesMany) : null;
  } else if (m > 0) {
    first = _count(m, locale, EventsStrings.minuteOne, EventsStrings.minuteTwo, EventsStrings.minutes, EventsStrings.minutesMany);
    second = null;
  } else {
    return EventsStrings.lessThanAMinute.tr();
  }
  return second == null ? first : EventsStrings.timeJoin.tr(namedArgs: {'first': first, 'second': second});
}

/// English: "1 day", "{count} days". Arabic: one, two, 3 to 10, and the rest, each its own key.
String _count(int n, String locale, String one, String two, String few, String many) {
  if (locale != 'ar') return (n == 1 ? one : few).tr(namedArgs: {'count': '$n'});
  if (n == 1) return one.tr();
  if (n == 2) return two.tr();
  return (n <= 10 ? few : many).tr(namedArgs: {'count': '$n'});
}
