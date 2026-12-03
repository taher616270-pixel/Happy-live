import 'package:utd_audio_room_kit/utd_audio_room_kit.dart' show UTDTokenDeniedException;

/// A ban handled once is handled for the whole entry. A provider that answered "banned" (it showed the dialog and took the user home) must not fetch
/// again nor show a second "you were expelled" dialog if it is asked once more (a kit that asks again after a failure did, 3.16.1). Once the ban is
/// [handled] the provider is refused at once with [UTDTokenDeniedException]: final, no fetch, no dialog.
class RoomBanLatch {
  bool _handled = false;

  bool get handled => _handled;

  /// The ban was answered (the dialog shown, the route popped): later asks of the provider do nothing.
  void markHandled() => _handled = true;

  /// Runs [ask] (the provider's real work) unless the ban was already handled: then the answer is the final refusal.
  Future<T> guard<T>(Future<T> Function() ask) async {
    if (_handled) throw const UTDTokenDeniedException('The ban was already handled', 'banned');
    return ask();
  }
}
