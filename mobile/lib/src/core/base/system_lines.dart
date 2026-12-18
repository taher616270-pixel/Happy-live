/// Marks a chat message object as a local "system line" (a notice only this
/// viewer sees, such as "X followed the host"). The marker lives outside the
/// message, so every chat keeps its own message class and the code that
/// draws a line asks here instead of importing the feature that makes it.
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
