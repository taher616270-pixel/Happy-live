part of 'package:general/src/features/profile/social/presentation/f_f_f_v/view/page/f_f_f_screen.dart';

/// The friends list's way to the friend requests page: the add-friend icon with the number of requests not seen yet.
class FriendRequestsAction extends StatefulWidget {
  const FriendRequestsAction({super.key});

  @override
  State<FriendRequestsAction> createState() => _FriendRequestsActionState();
}

class _FriendRequestsActionState extends State<FriendRequestsAction> {
  final FriendRequestsService _service = di<FriendRequestsService>();

  @override
  void initState() {
    super.initState();
    _service.refreshUnseen();
  }

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<int>(
      valueListenable: _service.unseen,
      builder: (context, count, _) => Stack(
        alignment: Alignment.center,
        children: [
          IconButton(
            tooltip: SocialStrings.friendRequests.tr(),
            icon: const Icon(Icons.person_add_alt_1_outlined),
            onPressed: () async {
              await Navigator.pushNamed(context, SocialRoutes.friendRequests);
              _service.refreshUnseen();
            },
          ),
          PositionedDirectional(top: AppSpace.xs, end: AppSpace.xs, child: IgnorePointer(child: AppCountDot(count: count))),
        ],
      ),
    );
  }
}
