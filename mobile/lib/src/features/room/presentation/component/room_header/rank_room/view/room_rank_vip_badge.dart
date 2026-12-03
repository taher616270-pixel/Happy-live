import 'package:general/src/core/base/user_fields.dart';

/// The `vip.badge` place args of a row of the room's rank sheet: a height and the shape the server sent (`vip_aspect`, width / height), never a
/// width, so the plate is fitted and not stretched. Without a shape the badge draws its own 3:1.
Map<String, Object?> roomRankVipBadgeArgs(UserExtras? extras, double height) {
  final value = double.tryParse(extras?.text('vip_aspect') ?? '');
  return {
    'image': extras?.text('vip_level_img'),
    'height': height,
    if (value != null && value > 0) 'aspect': value,
  };
}
