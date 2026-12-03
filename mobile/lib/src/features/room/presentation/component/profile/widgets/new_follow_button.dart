import 'package:general/src/features/room/room_strings.dart';
import 'package:general/src/features/room/room_assets.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/components/utd_stream/live_session.dart';
import 'package:general/src/core/base/place_actions.dart';
import 'package:general/src/components/utd_stream/user_in_room_model.dart';
import 'package:general/src/features/room/presentation/component/profile/new_profile_body.dart';
import 'package:general/src/core/services/connectivity_service.dart';

class NewFollowButton extends StatefulWidget {
  final UserInRoomModel userData;
  final bool initialIsFollow;

  const NewFollowButton({
    super.key,
    required this.userData,
    required this.initialIsFollow,
  });

  @override
  State<NewFollowButton> createState() => _NewFollowButtonState();
}

class _NewFollowButtonState extends State<NewFollowButton> {
  late bool _isFollowing;
  bool _isProcessing = false;

  @override
  void initState() {
    super.initState();
    _isFollowing = widget.initialIsFollow;
  }

  @override
  void didUpdateWidget(covariant NewFollowButton oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.userData.id != widget.userData.id) {
      _isFollowing = widget.initialIsFollow;
      _isProcessing = false;
    }
  }

  Future<void> _onFollowTap() async {
    final userId = widget.userData.id;
    if (userId == null) return;

    if (!ConnectivityService().isConnected) {
      AppToast.error(context, StringManager.unableToConnect.tr());
      return;
    }

    if (_isProcessing) return;

    _isProcessing = true;

    final wantFollow = !_isFollowing;
    setState(() {
      _isFollowing = wantFollow;
    });

    if (wantFollow) {
      // If this profile is the LIVE host, hide the broadcast-card pill and
      // post the one-per-session "followedLive" chat line (no-op otherwise).
      LiveSessions.current.noteHostFollowed(userId);
    }

    final outcome = await PlaceActions.run('social.follow', {
      'op': wantFollow ? 'follow' : 'unfollow',
      'userId': '$userId',
      'relationType': 'profile',
    });

    if (!mounted) return;
    setState(() {
      _isProcessing = false;
      if (!outcome.ok) _isFollowing = !wantFollow;
    });
    if (!outcome.ok && outcome.error != null) {
      AppToast.error(context, outcome.error!);
    }
  }

  @override
  Widget build(BuildContext context) {
    // a build without the social feature has nobody to follow
    if (!PlaceActions.available('social.follow')) return const SizedBox.shrink();

    return ProfileButtomWidget(
      context: context,
      title: _isFollowing
          ? RoomStrings.following.tr()
          : RoomStrings.follow.tr(),
      onTap: _onFollowTap,
      image: _isFollowing
          ? RoomAssets.roomProfileAddAttention
          : RoomAssets.roomProfileAttentioned,
    );
  }
}
