import 'package:general/src/features/room/room_controls_looks.dart';
import 'package:general/src/components/id_look/id_look_entity.dart';
import 'package:flutter/widgets.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/entities/my_data_entity.dart';
import 'package:general/src/components/utd_stream/user_in_room_model.dart';
import 'package:general/src/features/room/presentation/component/profile/new_profile_body.dart';
import 'package:general/src/features/room/presentation/component/profile/profile_body.dart';
import 'package:general/src/features/room/presentation/component/profile/profile_frame_preview.dart';
import 'package:general/src/features/room/room.dart';

/// The profile card exactly as the room draws it, filled with the CURRENT
/// user's real data and wearing [frame]. Nothing in it reacts to touch: it is a
/// preview, so follow / message / gift / profile buttons do nothing (app#203).
class ProfileCardPreview extends StatelessWidget {
  const ProfileCardPreview({
    super.key,
    this.frame,
    this.idValue,
    this.idStyle,
  });

  /// The frame being previewed; null = the one I wear.
  final ProfileFramePreview? frame;

  /// A special ID being previewed: its value and look replace mine on the
  /// card, everything else stays my real data.
  final String? idValue;
  final ImageColorEntity? idStyle;

  @override
  Widget build(BuildContext context) {
    final me = MyDataModel.getInstance();
    var userData = UserInRoomModel.fromMyData(me);
    if (idValue != null) {
      userData = userData.copyWith(
        uid: idValue,
        publicId: idValue,
        imageColorEntity: idStyle == null
            ? const ImageColorEntity()
            : ImageColorEntity(
                color: idStyle!.color, animation: idStyle!.animation),
        idImage: '',
      );
    }
    final id = '${me.id ?? 0}';
    // The store and the bag open outside any room: there is no room to read.
    final room = RoomData.instance.roomOrNull ?? EnterRoomModel();
    return IgnorePointer(
      child: roomPictureIcons
          ? NewProfileBody(
              roomData: room,
              userData: userData,
              isMyProfile: true,
              userId: id,
              preview: frame,
            )
          : ProfileBody(
              roomData: room,
              userData: userData,
              isMyProfile: true,
              userId: id,
              preview: frame,
            ),
    );
  }
}
