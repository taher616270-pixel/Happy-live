import 'package:flutter/widgets.dart';
import 'package:general/src/features/room/data/model/my_rooms_model.dart';

/// The rooms the signed-in user owns, as the rest of the app sees them. The
/// rooms feature loads them and provides the reader; a build without it has
/// nobody to provide it and [rooms] stays null.
abstract final class MyRoomsPort {
  const MyRoomsPort._();

  static MyRoomsModel? Function()? _read;

  /// Registering again (a container rebuild runs the modules again) replaces it.
  static void provide(MyRoomsModel? Function() read) => _read = read;

  static MyRoomsModel? get rooms => _read?.call();

  static Future<void> Function(BuildContext context, MyRoom? room)? _enter;

  /// The rooms feature's "open the room I own, or the create-room form when I
  /// own none".
  static void provideEntry(
          Future<void> Function(BuildContext context, MyRoom? room) enter) =>
      _enter = enter;

  /// A no-op when no rooms feature provided the flow.
  static Future<void> enterOwned(BuildContext context, MyRoom? room) async =>
      _enter?.call(context, room);

  static void clear() {
    _read = null;
    _enter = null;
  }
}
