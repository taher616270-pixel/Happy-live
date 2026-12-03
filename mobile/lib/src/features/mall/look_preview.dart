import 'package:general/src/features/mall/test_mall_bag_param.dart';
import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/places.dart';

/// The looks the store and the bag preview with another feature's own drawing,
/// so the preview is exactly what others will see. The ids are the keys of the
/// `mall.look_preview` place; whoever fills the place uses the same text.
abstract final class LookPreviewKind {
  const LookPreviewKind._();

  /// A profile frame on the user's profile card.
  static const String profileFrame = 'profile_frame';

  /// An entrance banner (wabble) as the app draws it.
  static const String entrance = 'entrance';

  /// A backdrop: the one picture a scene is drawn on (`image`), seats empty on it.
  static const String backdrop = 'backdrop';

  /// A seat shape: the open seat's picture (`image`) and the locked one's (`svg`).
  static const String seatShape = 'seat_shape';
}

/// The place the previews are drawn from. An entry's id is a
/// [LookPreviewKind]; its data holds `build`: a
/// `Widget Function(BuildContext, Map<String, Object?>)`: the item's `image`, `svg`, `type`, `name`, `idValue`, `idStyle`.
const String mallLookPreviewPlace = 'mall.look_preview';

/// The preview of [item] as a [kind], or null when nobody fills that kind: the
/// store then shows its plain preview.
Widget? lookPreviewFor(
  String kind,
  BuildContext context,
  TestMallBagParam item, {
  int? appBuild,
}) {
  final build = Places.entry(mallLookPreviewPlace, kind, appBuild: appBuild)
      ?.get<Widget Function(BuildContext, Map<String, Object?>)>('build');
  return build?.call(context, {
    'image': item.image,
    'svg': item.svg,
    'type': item.type,
    'name': item.name,
    'idValue': item.idValue,
    'idStyle': item.idStyle,
  });
}
