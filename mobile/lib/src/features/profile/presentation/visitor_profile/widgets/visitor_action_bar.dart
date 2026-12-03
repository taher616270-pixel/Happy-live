import 'package:general/src/features/profile/social/friend_requests/friend_requests_service.dart';
import 'package:general/src/features/profile/social/presentation/social_service.dart';
import 'package:general/src/features/profile/social/social_strings.dart';
import 'package:general/src/features/profile/profile_strings.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/entities/user_entity.dart';

/// The bottom bar of a visited profile (the follow button is only about following: a friendship starting or ending never moves it): one row of kit buttons of one size, beside each other. Chat comes from the place `chats.open` (nothing
/// without the chat feature), follow is the profile's own, and the friend request is the one button the two stand for (ask, cancel); when he
/// asked me, accept and decline sit in a row above.
class VisitorActionBar extends StatefulWidget {
  final UserEntity? user;

  const VisitorActionBar({super.key, required this.user});

  @override
  State<VisitorActionBar> createState() => _VisitorActionBarState();
}

class _VisitorActionBarState extends State<VisitorActionBar> {
  final FriendRequestsService _requests = di<FriendRequestsService>();
  bool isFollow = false;
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    isFollow = widget.user?.extras.flag('is_follow') ?? false;
    // the state held from an earlier visit is not trusted: it is asked again each time the page opens
    _requests.refresh('${widget.user?.id ?? 0}');
  }

  Future<void> _toggleFollow() async {
    final userId = '${widget.user?.id ?? 0}';
    final was = isFollow;
    setState(() => isFollow = !was);
    final social = di<SocialService>();
    final outcome = await (was ? social.unfollow(userId) : social.follow(userId));
    if (!mounted || outcome.ok) return;
    setState(() => isFollow = was);
  }

  Future<void> _run(Future<FriendOutcome> Function() action, {String? done}) async {
    if (_busy) return;
    setState(() => _busy = true);
    final outcome = await action();
    if (!mounted) return;
    setState(() => _busy = false);
    if (outcome.ok) {
      if (done != null) AppToast.success(context, done.tr());
    } else if (outcome.error != null) {
      AppToast.error(context, outcome.error!);
    }
  }

  void _openChat() {
    final user = widget.user;
    Places.entry('chats.open', 'chats')?.get<Future<void> Function(BuildContext, Map<String, Object?>)>('openConversation')?.call(
      context,
      <String, Object?>{'hasColorName': false, 'name': user?.name ?? '', 'image': user?.profile?.image ?? '', 'userId': '${user?.id ?? 0}'},
    );
  }

  /// The row would hold three buttons (chat, follow, request).
  bool _crowded = false;

  Widget _button(String label, VoidCallback? onPressed, {AppButtonVariant variant = AppButtonVariant.secondary, IconData? icon}) => AppButton(
        label: label,
        variant: variant,
        size: AppButtonSize.md,
        onPressed: onPressed,
        leading: icon == null ? null : Icon(icon),
      );

  /// What the request buttons are by where the two stand: the one for the main row, and the pair that answers him.
  _Friend _friend(FriendRelation relation, String userId) {
    return switch (relation.state) {
      FriendState.none => _Friend(inRow: _button(SocialStrings.sendFriendRequest.tr(), _busy ? null : () => _run(() => _requests.send(userId), done: SocialStrings.requestSent), icon: Icons.person_add_alt_1_outlined)),
      FriendState.sent => _Friend(inRow: _button(SocialStrings.cancelRequest.tr(), _busy ? null : () => _run(() => _requests.cancelTo(userId)))),
      FriendState.received => _Friend(
          answers: Row(children: [
            Expanded(child: _button(SocialStrings.declineRequest.tr(), _busy ? null : () => _run(() => _requests.declineFrom(userId)))),
            SizedBox(width: AppSpace.sm.w),
            Expanded(child: _button(SocialStrings.acceptRequest.tr(), _busy ? null : () => _run(() => _requests.acceptFrom(userId), done: SocialStrings.requestAccepted), variant: AppButtonVariant.primary)),
          ]),
        ),
      FriendState.unknown || FriendState.friends || FriendState.self => const _Friend(),
    };
  }

  @override
  Widget build(BuildContext context) {
    final id = widget.user?.id;
    final userId = '${id ?? 0}';
    final chat = Places.entries('chats.open').isNotEmpty;
    return ValueListenableBuilder<FriendRelation>(
      valueListenable: _requests.relationOf(userId),
      builder: (context, relation, _) {
        _crowded = chat && relation.state != FriendState.friends && relation.state != FriendState.received && relation.state != FriendState.unknown && relation.state != FriendState.self;
        final friend = id == null ? const _Friend() : _friend(relation, userId);
        // chat, follow and the request would be three narrow buttons with cut words: the request takes the full row above instead
        final requestAbove = _crowded && friend.inRow != null;
        return AppActionBar(
          above: requestAbove ? friend.inRow : friend.answers,
          children: [
            if (chat) _button(ProfileStrings.messageButton.tr(), _openChat, variant: AppButtonVariant.primary, icon: Icons.chat_bubble_rounded),
            _button((isFollow ? ProfileStrings.followed : ProfileStrings.follow).tr(), _toggleFollow, icon: isFollow ? Icons.check : Icons.add),
            if (friend.inRow != null && !requestAbove) friend.inRow!,
          ],
        );
      },
    );
  }
}

/// What the request stands for in the bar: the one button of the row, or the pair that answers him above it.
class _Friend {
  const _Friend({this.inRow, this.answers});

  final Widget? inRow;
  final Widget? answers;
}
