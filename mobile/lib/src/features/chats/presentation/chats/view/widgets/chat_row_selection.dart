import 'package:flutter/foundation.dart';
import 'package:flutter/services.dart' show HapticFeedback;
import 'package:flutter/widgets.dart';

/// The rows picked by a long press in the chats page (their local ids). While there are any, the page is selecting: a tap picks or drops a
/// row, and the selection bar takes the place of the header. The channels on the status page read the same one through [ChatSelectionScope].
class ChatRowSelection extends ChangeNotifier {
  final Set<int> _ids = {};

  bool get selecting => _ids.isNotEmpty;

  Set<int> get ids => Set.unmodifiable(_ids);

  bool has(int roomLocalId) => _ids.contains(roomLocalId);

  void toggle(int roomLocalId) {
    HapticFeedback.selectionClick();
    if (!_ids.remove(roomLocalId)) _ids.add(roomLocalId);
    notifyListeners();
  }

  void clear() {
    if (_ids.isEmpty) return;
    _ids.clear();
    notifyListeners();
  }
}

/// Gives the rows below the chats page their [ChatRowSelection]; null where there is none (a row outside the page has no selection).
class ChatSelectionScope extends InheritedNotifier<ChatRowSelection> {
  const ChatSelectionScope({super.key, required ChatRowSelection selection, required super.child}) : super(notifier: selection);

  static ChatRowSelection? maybeOf(BuildContext context) => context.dependOnInheritedWidgetOfExactType<ChatSelectionScope>()?.notifier;
}
