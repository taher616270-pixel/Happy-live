import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/slot_registry.dart';

/// A small control a feature puts next to the user's name in the profile
/// header (an arrow that opens a menu, say). Every profile skin
/// draws [ProfileHeaderActions] in the same place and knows none of the
/// features; [builder] draws the control and handles its own tap.
class ProfileHeaderAction implements SlotEntry {
  const ProfileHeaderAction({
    required this.id,
    required this.order,
    required this.builder,
    this.feature,
  });

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;

  final Widget Function(BuildContext context) builder;
}

final SlotRegistry<ProfileHeaderAction> profileHeaderActions =
    SlotRegistry<ProfileHeaderAction>('profile.header_action');

/// The visible actions in a row; nothing at all while none is registered or
/// the owning feature is closed on the server.
class ProfileHeaderActions extends StatelessWidget {
  const ProfileHeaderActions({super.key});

  @override
  Widget build(BuildContext context) {
    final entries = profileHeaderActions.visible();
    if (entries.isEmpty) return const SizedBox.shrink();
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [for (final e in entries) e.builder(context)],
    );
  }
}
