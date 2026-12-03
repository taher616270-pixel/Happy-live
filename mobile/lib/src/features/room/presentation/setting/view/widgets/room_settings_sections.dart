import 'package:flutter/material.dart';
import 'package:general/src/core/base/slot_registry.dart';
import 'package:general/src/features/room/room_slots.dart';
import 'package:general/src/features/room/presentation/setting/view/widgets/room_info_widgets.dart';

/// The rows other features add to the room information screen (the slot `room.settings_section`). Draws what is registered and open on
/// the server, in order, and nothing at all while the registry is empty - the screen works the same without any of them.
class RoomSettingsSections extends StatelessWidget {
  const RoomSettingsSections({
    required this.roomId,
    required this.isOwner,
    this.registry,
    super.key,
  });

  final int roomId;
  final bool isOwner;

  /// Test seam: a registry other than the app's.
  final SlotRegistry<RoomSettingsSection>? registry;

  static Widget _row({
    Key? key,
    required IconData icon,
    required String title,
    String? value,
    Widget? valueWidget,
    VoidCallback? onTap,
  }) =>
      RoomInfoRow(
        key: key,
        icon: icon,
        title: title,
        value: value,
        valueWidget: valueWidget,
        onTap: onTap,
      );

  @override
  Widget build(BuildContext context) {
    final subject = RoomSettingsSubject(roomId: roomId, isOwner: isOwner, row: _row);
    final sections = (registry ?? roomSettingsSections).visible();
    if (sections.isEmpty) return const SizedBox.shrink();
    return Column(
      mainAxisSize: MainAxisSize.min,
      children: [for (final s in sections) s.builder(context, subject)],
    );
  }
}
