import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/slot_registry.dart';
import 'package:general/src/core/base/slots.dart';

/// A small decoration on the profile header's avatar (a partner's face, a
/// small mark). [builder] returns null when this user has nothing to show;
/// the header lays the answers over the avatar in order, and widens its
/// stack by the largest [extraWidth] among the ones drawn.
class ProfileAvatarMark implements SlotEntry {
  const ProfileAvatarMark({
    required this.id,
    required this.order,
    required this.builder,
    this.feature,
    this.extraWidth = 0,
  });

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;

  /// How much wider than the avatar the mark makes the header stack.
  final double extraWidth;
  final Widget? Function(BuildContext context, UserProfileSubject subject)
      builder;
}

final SlotRegistry<ProfileAvatarMark> profileAvatarMarks =
    SlotRegistry<ProfileAvatarMark>('profile.avatar_mark');
