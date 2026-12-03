import 'package:general/src/core/base/user_fields.dart';
import 'package:general/src/features/profile/profile_reads.dart';

/// How the room dresses the sender's name in a chat line: the emblem and the
/// colour the profile's `profile.name_look` place gives. The composer asks here
/// so it names no other feature itself.
class RoomSenderLook {
  const RoomSenderLook({this.emblem = '', this.nameColor = ''});

  final String emblem;
  final String nameColor;

  static RoomSenderLook of(UserExtras? extras) {
    final look = ProfileNameLook.of(extras);
    return RoomSenderLook(emblem: look.emblem, nameColor: look.nameColor);
  }
}
