/// Marks a chat message object as a local "system line" (a notice only this
/// viewer sees, such as "X followed the host"). The marker lives outside the
/// message, so the audio and live chats keep their own message classes and the
/// code that draws a line asks here instead of importing the room feature.
abstract final class SystemLines {
  const SystemLines._();

  static final Expando<bool> _marked = Expando<bool>('systemLine');

  /// Marks [message] and returns it.
  static T mark<T extends Object>(T message) {
    _marked[message] = true;
    return message;
  }

  static bool isMarked(Object? message) =>
      message != null && _marked[message] == true;
}
