import 'package:general/src/features/room/room_controls_looks.dart';
import 'package:general/src/components/id_look/id_view.dart';
import 'package:general/src/components/id_look/id_look_of_user.dart';
import 'package:general/src/features/room/room_strings.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/entities/my_data_entity.dart';
import 'package:general/src/components/utd_stream/user_in_room_model.dart';
import 'package:general/src/features/room/presentation/component/profile/new_profile_body.dart';
import 'package:general/src/features/room/presentation/component/profile/profile_body.dart';
import 'package:general/src/features/room/room.dart';

/// The room's profile card as a popup sheet — the same card a seat tap
/// opens. Every user tap inside the room (seat, message, rank, room info)
/// lands here, not on the full profile page; the card's own identity strip
/// is the way on to the full profile, as on the UTD layer.
void showRoomProfileCard(BuildContext context, String userId) {
  final id = int.tryParse(userId) ?? 0;
  if (id <= 0) return;
  final navCtx = navKey.currentContext ?? context;
  showAppBottomSheet(navCtx, bare: true, child: UserRoomProfile(
      userId: userId,
      roomData: RoomData.instance.room,
    ),
  );
}

class UserRoomProfile extends StatefulWidget {
  final EnterRoomModel roomData;
  final String userId;

  const UserRoomProfile({
    super.key,
    required this.roomData,
    required this.userId,
  });

  @override
  State<UserRoomProfile> createState() => _UserRoomProfileState();
}

class _UserRoomProfileState extends State<UserRoomProfile> {
  EnterRoomModel get roomData => widget.roomData;
  String get userId => widget.userId;

  /// The server's current answer for this user. The cached copy is drawn at
  /// once and may be hours old: a special ID restyled in the panel, a frame or
  /// a VIP bought since. This replaces it as soon as the server answers.
  UserInRoomModel? _fresh;

  @override
  void initState() {
    super.initState();
    final id = int.tryParse(userId) ?? 0;
    if (id > 0 && _hasCachedCopy(id)) _refresh(id);
  }

  bool _hasCachedCopy(int id) {
    try {
      return UsersCache().getUser(id) != null;
    } catch (_) {
      return false;
    }
  }

  Future<void> _refresh(int id) async {
    final fresh = (await getUsersByIds([id], forceRefresh: true))[id];
    if (fresh != null && mounted) setState(() => _fresh = fresh);
  }

  @override
  Widget build(BuildContext context) {
    final int id = int.tryParse(userId) ?? 0;

    // Guard: a non-numeric/invalid identity collapses to 0. Never read the cache
    // or fetch with id 0 — the Hive cache key "0" gets poisoned by earlier failed
    // lookups, so id-0 reads return a DIFFERENT (previously tapped) user. Show the
    // graceful empty state instead of someone else's profile.
    if (id <= 0) {
      return _emptyProfile(context);
    }

    UserInRoomModel? cachedUser;
    try {
      cachedUser = UsersCache().getUser(id);
    } catch (_) {}
    if (cachedUser != null) {
      return _buildProfileBody(_fresh ?? cachedUser);
    }

    return FutureBuilder<UserInRoomModel?>(
      future: getUsersByIds([id]).then((map) => map[id]),
      builder: (context, snapshot) {
        // Show loading while waiting for data
        if (snapshot.connectionState == ConnectionState.waiting) {
          return ConstrainedBox(
            constraints: BoxConstraints(
              maxHeight: MediaQuery.sizeOf(context).height * 0.4,
              minHeight: 300.h,
            ),
            child: Container(
              decoration: BoxDecoration(
                color: ColorManager.whiteGrey,
                borderRadius:
                    BorderRadius.vertical(top: Radius.circular(AppRadius.sm.r)),
              ),
              child: const Center(
                child: AppLoading(color: PinnedColors.gold),
              ),
            ),
          );
        }

        // If data is null after loading (API failed or user not found)
        if (snapshot.data == null) {
          return _emptyProfile(context);
        }

        return _buildProfileBody(snapshot.data!);
      },
    );
  }

  Widget _emptyProfile(BuildContext context) {
    return ConstrainedBox(
      constraints: BoxConstraints(
        maxHeight: MediaQuery.sizeOf(context).height * 0.4,
        minHeight: 300.h,
      ),
      child: Container(
        decoration: BoxDecoration(
          color: ColorManager.whiteGrey,
          borderRadius: BorderRadius.vertical(top: Radius.circular(AppRadius.sm.r)),
        ),
        child: Center(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Icon(Icons.error_outline, size: 48.w, color: ColorManager.grey),
              AppSpace.md.hBox,
              TextWidget(
                RoomStrings.error.tr(),
                style: context.bodyMedium.colorExt(ColorManager.grey),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildProfileBody(UserInRoomModel cached) {
    var userData = cached;
    final myId = MyDataModel.getInstance().id;
    final isMyProfile = myId != null && myId.toString() == userId;
    // The cached copy of my own profile can predate a frame I just put on;
    // MyData is always current for me.
    final myFrameId = MyDataModel.getInstance().extras.text('profile_frame_id');
    if (isMyProfile && myFrameId.isNotEmpty) {
      userData = userData.copyWith(profileFrameId: myFrameId);
    }
    // Same for the ID look: the panel can restyle a special ID after it was
    // bought, and the cached copy (kept for hours) shows the old look.
    if (isMyProfile) {
      userData = withMyIdLook(userData, MyDataModel.getInstance());
    }
    return roomPictureIcons
        ? NewProfileBody(
            roomData: roomData,
            userData: userData,
            userId: userId,
            isMyProfile: isMyProfile,
          )
        : ProfileBody(
            roomData: roomData,
            userData: userData,
            userId: userId,
            isMyProfile: isMyProfile,
          );
  }
}

/// [user] with the ID value and look MyData holds now (special ID, its color
/// and effect), for the card of my own profile.
UserInRoomModel withMyIdLook(UserInRoomModel user, MyDataEntity me) {
  final uid = me.uidText;
  return user.copyWith(
    uid: uid.isNotEmpty ? uid : null,
    publicId: me.shownId.isNotEmpty ? me.shownId : null,
    imageColorEntity: me.imageColorEntity,
    idImage: IdViews.of(me.extras).image,
    specialId: IdViews.of(me.extras).number,
  );
}
