import 'package:general/src/features/live/live_strings.dart';
import 'package:general/src/features/live/live_assets.dart';

import 'package:general/src/core/index.dart';
import 'package:general/src/components/utd_stream/live_session.dart' show LiveSessions;
import 'package:general/src/core/base/place_actions.dart';
import 'package:general/src/components/utd_stream/user_in_room_model.dart';
import 'package:general/src/core/services/connectivity_service.dart';

class LiveNewFollowButton extends StatefulWidget {
  final UserInRoomModel userData;
  final bool initialIsFollow;

  const LiveNewFollowButton({
    super.key,
    required this.userData,
    required this.initialIsFollow,
  });

  @override
  State<LiveNewFollowButton> createState() => _NewFollowButtonState();
}

class _NewFollowButtonState extends State<LiveNewFollowButton> {
  late bool _isFollowing;
  bool _isProcessing = false;

  @override
  void initState() {
    super.initState();
    _isFollowing = widget.initialIsFollow;
  }

  @override
  void didUpdateWidget(covariant LiveNewFollowButton oldWidget) {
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

    return AppButton(
      label: _isFollowing ? LiveStrings.following : LiveStrings.follow,
      onPressed: _onFollowTap,
      variant: AppButtonVariant.secondary,
      size: AppButtonSize.xs,
      expand: false,
      isLoading: _isProcessing,
      leading: Image.asset(
        _isFollowing ? LiveAssets.profileAddAttention : LiveAssets.profileAttentioned,
        fit: BoxFit.contain,
      ),
    );
  }
}
