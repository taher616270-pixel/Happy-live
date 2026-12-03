import 'package:equatable/equatable.dart';

/// Where an event is, as the list groups it.
enum EventHubState { live, upcoming, ended }

/// One card of the events tab, as `GET /api/events` answers it. The server words the title and the sentence in the person's language and
/// says the state; the app only moves the state forward while the screen is open (an event that ends or starts under the reader's eyes).
class EventHubItem extends Equatable {
  const EventHubItem({
    required this.type,
    required this.title,
    required this.subtitle,
    required this.state,
    required this.startsAt,
    required this.endsAt,
    required this.url,
    required this.order,
  });

  final String type;
  final String title;
  final String subtitle;

  /// The state at the moment the server answered.
  final EventHubState state;
  final DateTime startsAt;
  final DateTime endsAt;

  /// The address of the event's page; empty when the server has none.
  final String url;
  final int order;

  /// A card the server sent without a type, a title or readable dates is dropped by the list (null here).
  static EventHubItem? tryParse(Object? json) {
    if (json is! Map) return null;
    final type = json['type']?.toString() ?? '';
    final title = json['title']?.toString() ?? '';
    final startsAt = DateTime.tryParse(json['starts_at']?.toString() ?? '');
    final endsAt = DateTime.tryParse(json['ends_at']?.toString() ?? '');
    final state = switch (json['state']?.toString()) {
      'live' => EventHubState.live,
      'upcoming' => EventHubState.upcoming,
      'ended' => EventHubState.ended,
      _ => null,
    };
    if (type.isEmpty || title.isEmpty || startsAt == null || endsAt == null || state == null) return null;
    return EventHubItem(
      type: type,
      title: title,
      subtitle: json['subtitle']?.toString() ?? '',
      state: state,
      startsAt: startsAt,
      endsAt: endsAt,
      url: json['url']?.toString() ?? '',
      order: int.tryParse(json['order']?.toString() ?? '') ?? 0,
    );
  }

  /// The state at [now]: the server's, moved forward when the clock has passed the start or the end. It never goes back.
  EventHubState stateAt(DateTime now) {
    if (state == EventHubState.ended || !now.isBefore(endsAt)) return EventHubState.ended;
    if (state == EventHubState.live || !now.isBefore(startsAt)) return EventHubState.live;
    return EventHubState.upcoming;
  }

  @override
  List<Object?> get props => [type, title, subtitle, state, startsAt, endsAt, url, order];
}

/// The list as the screen groups it at [now]: live (ends soonest first), upcoming (starts soonest first), ended (ended last first).
/// A tie keeps the order the features gave.
Map<EventHubState, List<EventHubItem>> groupEvents(List<EventHubItem> items, DateTime now) {
  final out = {for (final s in EventHubState.values) s: <EventHubItem>[]};
  for (final e in items) {
    out[e.stateAt(now)]!.add(e);
  }
  int byOrder(EventHubItem a, EventHubItem b) => a.order.compareTo(b.order);
  out[EventHubState.live]!.sort((a, b) => a.endsAt.compareTo(b.endsAt) != 0 ? a.endsAt.compareTo(b.endsAt) : byOrder(a, b));
  out[EventHubState.upcoming]!.sort((a, b) => a.startsAt.compareTo(b.startsAt) != 0 ? a.startsAt.compareTo(b.startsAt) : byOrder(a, b));
  out[EventHubState.ended]!.sort((a, b) => b.endsAt.compareTo(a.endsAt) != 0 ? b.endsAt.compareTo(a.endsAt) : byOrder(a, b));
  return out;
}
