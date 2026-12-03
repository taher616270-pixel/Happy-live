import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter/widgets.dart';
import 'package:get_it/get_it.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';
import 'package:general/src/core/base/internal_slot.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/api.dart';
import 'package:general/src/features/room/room_assets.dart';

/// The place the room opens the company's games from: `games.picker` takes `{context}` and shows the list of games (the picked one is launched by
/// `games.launch`). The room never knows the games feature; nobody fills the place when UTD Games is off or not installed.
const String roomGamesPickerPlace = 'games.picker';

/// What the button is called: a translation key.
const String roomGamesTitleKey = 'voice_rooms.games.title';

/// The key the panel lists the button's picture under (`slots.app_icons` of the voice rooms).
const String roomGamesIconKey = 'voice_rooms.bar.games';

/// Whether the user may play now: the answer of the place (it flips mid-session, e.g. on joining an agency).
bool get roomGamesAvailable => Places.flag(roomGamesPickerPlace, 'available');

/// Tells the bottom bar to build again when the answer of [roomGamesAvailable] changes: it follows the signed-in user's data while somebody
/// listens (the bar), asks the answer on each change of that data and tells only when the answer is not the one it told last, and lets go of
/// the data when nobody listens. [source] is the stream of changes and [answer] the question; a test gives its own.
class RoomGamesAvailability extends ChangeNotifier {
  RoomGamesAvailability([Stream<Object?> Function()? source, bool Function()? answer])
      : _source = source ?? _userData,
        _answer = answer ?? (() => roomGamesAvailable);

  final Stream<Object?> Function() _source;
  final bool Function() _answer;
  StreamSubscription<Object?>? _subscription;
  bool? _last;

  static Stream<Object?> _userData() =>
      GetIt.I.isRegistered<FetchUserDataBloc>() ? GetIt.I<FetchUserDataBloc>().stream : const Stream<Object?>.empty();

  @override
  void addListener(VoidCallback listener) {
    super.addListener(listener);
    if (_subscription != null) return;
    _last = _answer();
    _subscription = _source().listen((_) {
      final now = _answer();
      if (now == _last) return;
      _last = now;
      notifyListeners();
    });
  }

  @override
  void removeListener(VoidCallback listener) {
    super.removeListener(listener);
    if (!hasListeners) {
      _subscription?.cancel();
      _subscription = null;
      _last = null;
    }
  }

  /// A listener is attached to the source now (tests).
  @visibleForTesting
  bool get isFollowing => _subscription != null;
}

final RoomGamesAvailability roomGamesAvailability = RoomGamesAvailability();

/// The games button of the bottom bar. It exists only while something fills [roomGamesPickerPlace] and answers `available`: the builder gives null
/// otherwise, so the bar adds neither the button nor the gap that goes with it, and builds again when the answer changes.
final InternalSlot<RoomBarButton> roomGamesBarButton = InternalSlot<RoomBarButton>(
  id: 'room_games',
  order: 40,
  feature: 'voice_rooms',
  builder: RoomBarButton(
    newLook: RoomBarAnchor.actions,
    defaultLook: RoomBarAnchor.afterMic,
    rebuildOn: () => roomGamesAvailability,
    keepsBarPlace: true,
    build: (context, viewer) => roomGamesAvailable ? const RoomGamesButton() : null,
  ),
);

void registerRoomGamesButton() => roomBarButtonSlot.register(roomGamesBarButton);

class RoomGamesButton extends StatelessWidget {
  const RoomGamesButton({super.key});

  @override
  Widget build(BuildContext context) {
    return Semantics(
      button: true,
      label: roomGamesTitleKey.tr(),
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: () => Places.call(roomGamesPickerPlace, {'context': context}),
        child: AppFeatureIcon(
          iconKey: roomGamesIconKey,
          fallbackAsset: RoomAssets.gamesBar,
          size: 35.h,
        ),
      ),
    );
  }
}
