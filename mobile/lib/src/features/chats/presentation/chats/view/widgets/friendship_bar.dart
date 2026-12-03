import 'package:general/src/core/base/place_actions.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/chats/chats.dart';
import 'package:general/src/features/chats/chat_strings.dart';

/// What the profile answers on the friendship place (read by key; the chat imports nothing of it).
const String friendshipPlace = 'social.friendship';

/// The strip at the top of a one-to-one conversation with someone who is not a friend: "friend request", or "request sent"
/// with a cancel, or accept and decline when they asked first. The state and the operations are the profile's (`social.friendship`);
/// without it, or once they are friends, or for yourself, nothing is drawn.
class FriendshipBar extends StatelessWidget {
  const FriendshipBar({super.key, required this.userId});

  final String userId;

  @override
  Widget build(BuildContext context) {
    if (!PlaceActions.available(friendshipPlace)) return const SizedBox.shrink();
    final relation = Places.read<ValueListenable<Map<String, Object?>> Function(String)>(friendshipPlace, 'relation')?.call(userId);
    if (relation == null) return const SizedBox.shrink();
    return ValueListenableBuilder<Map<String, Object?>>(
      valueListenable: relation,
      builder: (context, value, _) {
        final state = '${value['state'] ?? 'none'}';
        if (state != 'none' && state != 'sent' && state != 'received') return const SizedBox.shrink();
        return Padding(
          padding: context.paddingSymmetric(horizontal: AppSpace.md, vertical: AppSpace.xs),
          child: Row(
            children: [
              for (final (index, action) in _actions(state).indexed) ...[
                if (index > 0) AppSpace.sm.wBox,
                if (action.op == null)
                  Expanded(
                    child: Text(
                      action.label.tr(),
                      key: const ValueKey('friendship_sent_label'),
                      textAlign: TextAlign.center,
                      style: context.bodyMedium.colorExt(AppRole.textSecondary),
                    ),
                  )
                else
                  Expanded(
                    child: AppButton(
                      label: action.label,
                      size: AppButtonSize.sm,
                      variant: action.op == 'cancel' || action.op == 'decline' ? AppButtonVariant.secondary : AppButtonVariant.primary,
                      onPressed: () => _run(action.op!),
                    ),
                  ),
              ],
            ],
          ),
        );
      },
    );
  }

  List<({String label, String? op})> _actions(String state) => switch (state) {
        'sent' => [
            (label: ChatStrings.friendRequestSent, op: null),
            (label: ChatStrings.cancelFriendRequest, op: 'cancel'),
          ],
        'received' => [
            (label: ChatStrings.acceptFriendRequest, op: 'accept'),
            (label: ChatStrings.declineFriendRequest, op: 'decline'),
          ],
        _ => [(label: ChatStrings.friendRequest, op: 'send')],
      };

  void _run(String op) => PlaceActions.fire(friendshipPlace, {'op': op, 'userId': userId});
}
