import 'package:general/src/features/room/room_strings.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/components/utd_stream/live_session.dart';
import 'package:general/src/core/base/place_actions.dart';
import 'package:general/src/components/utd_stream/user_in_room_model.dart';
import 'package:general/src/core/services/connectivity_service.dart';

class FollowButton extends StatefulWidget {
  final UserInRoomModel userData;
  final bool initialIsFollow;

  const FollowButton({
    super.key,
    required this.userData,
    required this.initialIsFollow,
  });

  @override
  State<FollowButton> createState() => _FollowButtonState();
}

class _FollowButtonState extends State<FollowButton> {
  late bool _isFollowing;
  bool _isProcessing = false;

  @override
  void initState() {
    super.initState();
    _isFollowing = widget.initialIsFollow;
  }

  @override
  void didUpdateWidget(covariant FollowButton oldWidget) {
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

    return InkWell(
      onTap: _onFollowTap,
      child: Container(
        padding: context.paddingSymmetric(
          horizontal: 20.w,
          vertical: 8.h,
        ),
        decoration: BoxDecoration(
          color: ColorManager.white,
          border: Border.all(
            color: Colors.grey.withValues(alpha: 0.4),
          ),
          borderRadius: 30.radius,
        ),
        child: Row(
          children: [
            Icon(
              _isFollowing ? Icons.favorite : Icons.favorite_border,
              color: ColorManager.black,
              size: 15.h,
            ),
            AppSpace.xs.wBox,
            TextWidget(
              _isFollowing
                  ? RoomStrings.following.tr()
                  : RoomStrings.follow.tr(),
              style: Theme.of(context).textTheme.bodySmall?.copyWith(
                    color: PinnedColors.textPrimary,
                    fontSize: AppText.minSize.sp,
                    fontWeight: FontWeight.w500,
                  ),
            ),
          ],
        ),
      ),
    );
  }
}
