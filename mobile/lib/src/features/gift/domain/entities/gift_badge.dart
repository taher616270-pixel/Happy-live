import 'package:equatable/equatable.dart';

/// A badge a feature put on a gift (an event, a weekly race): final text in the reader's language, an optional #RRGGBB and an optional icon url.
/// The server sends them as `badges` on every gift of the box, whatever section it sits in.
class GiftBadge extends Equatable {
  final String text;
  final String? color;
  final String? icon;

  /// The key of the event the badge belongs to (lower case words joined by `_`), or null; the events feature styles it through the
  /// `gift.badge_style` place, the gifts know no event by name.
  final String? event;

  const GiftBadge({required this.text, this.color, this.icon, this.event});

  /// The badges of one gift from the server's list; an entry with no text is dropped.
  static List<GiftBadge> listFrom(Object? json) {
    if (json is! List) return const [];

    return [
      for (final item in json)
        if (item is Map && item['text'] is String && (item['text'] as String).trim().isNotEmpty)
          GiftBadge(
            text: (item['text'] as String).trim(),
            color: item['color'] is String ? item['color'] as String : null,
            icon: item['icon'] is String ? item['icon'] as String : null,
            event: item['event'] is String && (item['event'] as String).isNotEmpty ? item['event'] as String : null,
          ),
    ];
  }

  @override
  List<Object?> get props => [text, color, icon, event];
}
