/// A system event (the picture changed, someone joined) has no words, so the room keeps the event's name where a message's
/// words would be, behind a mark no person can type. The row of the room asks [eventOf] and says the event in the add-on's
/// own words (the group or channel); a row that does not know the mark shows nothing for it, never the mark.
abstract final class ChatSystemPreview {
  static const String _prefix = '\u0001system:';

  static String mark(String event) => '$_prefix$event';

  /// The event named by [text], or null when [text] is words.
  static String? eventOf(String? text) {
    if (text == null || !text.startsWith(_prefix)) return null;
    final event = text.substring(_prefix.length);
    return event.isEmpty ? null : event;
  }
}
