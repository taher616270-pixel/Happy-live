import 'package:general/src/features/room/api.dart';

/// Whether the room's charisma round is on (the layer over the seats). The charisma owns it; the room only asks the activities.
abstract final class CharismaVisibility {
  static final EqualityValueNotifier<bool> visible = EqualityValueNotifier<bool>(false);
}
