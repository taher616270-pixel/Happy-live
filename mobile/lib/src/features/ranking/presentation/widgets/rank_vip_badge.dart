import 'package:general/src/core/base/user_fields.dart';

/// What the badge draws when nobody told its shape (the same 3:1 as `VipBadge.fallbackAspect`).
const double _fallbackAspect = 3;

/// The `vip.badge` place args of a ranking row's VIP plate: a height and the shape the server sent (`vip_aspect`, width / height), never a
/// width, so the plate is fitted and not stretched. Without a shape the badge draws its own 3:1.
///
/// With [maxWidth] (the space the place leaves the plate) the width is min(height x aspect, maxWidth): the shape is capped, so the picture is
/// fitted smaller in its box (contain) and the row neither clips it nor stretches it.
Map<String, Object?> rankVipBadgeArgs(UserExtras? extras, double height, {String? image, double? maxWidth}) {
  var aspect = rankVipAspect(extras);
  if (maxWidth != null) {
    final cap = maxWidth / height;
    aspect = (aspect ?? _fallbackAspect) > cap ? cap : aspect;
  }
  return {
    'image': image ?? extras?.text('vip_level_img'),
    'height': height,
    if (aspect != null) 'aspect': aspect,
  };
}

/// `vip_aspect` of a row: at the top of the extras, or inside the `vip` block; null when absent or not a positive number.
double? rankVipAspect(UserExtras? extras) {
  if (extras == null) return null;
  final raw = extras.text('vip_aspect');
  final value = double.tryParse(raw.isNotEmpty ? raw : '${extras.object('vip')?['vip_aspect'] ?? ''}');
  return value != null && value > 0 ? value : null;
}
