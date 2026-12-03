import 'package:flutter/widgets.dart';
import 'package:general/src/features/live/engine/live_user_profile.dart';
import 'package:general/src/features/live/engine/models/stream_model.dart';
import 'package:general/src/features/live/presentation/profile/live_profile_card.dart';
import 'package:general/src/features/live/presentation/profile/live_role_helper.dart';

/// The broadcast's person panel and role change, handed to the add-ons
/// (the PK screen shows the same panel) through [LiveUserProfilePort].
class LiveUserProfilesImpl implements LiveUserProfiles {
  const LiveUserProfilesImpl();

  @override
  Widget profile({required String userId, required StreamModel roomData}) =>
      LiveProfileCard(userId: userId, roomData: roomData);

  @override
  Future<void> changeRole({
    required String id,
    required String name,
    required String role,
  }) =>
      changeUserRole(id: id, name: name, role: role);
}
