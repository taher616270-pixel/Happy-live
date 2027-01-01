import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/widgets/image_view_widget.dart';

/// The VIP badge image. Other features draw it through the `vip.badge` place
/// (args: `image` String, `height` num, optional `aspect` num = width / height, `boxFit` BoxFit).
/// The badge is fitted (never stretched), so its width is worked out here from the height and the shape ([fallbackAspect] 3:1 when
/// nobody told); a caller that sends a `height` gets no empty edges. A caller that sends only a `width` keeps it.
class VipBadge extends StatelessWidget {
  const VipBadge({super.key, this.image, this.boxFit, this.height, this.width, this.aspect});

  static const double fallbackAspect = 3;

  final String? image;
  final BoxFit? boxFit;
  final double? height;
  final double? width;
  final double? aspect;

  /// The width and height the badge is drawn in.
  (double, double) get box {
    final shape = aspect != null && aspect! > 0 ? aspect! : fallbackAspect;
    if (height != null) return (height! * shape, height!);
    if (width != null) return (width!, width! / shape);
    final h = 18.h;
    return (h * shape, h);
  }

  @override
  Widget build(BuildContext context) {
    final url = image ?? '';
    if (url.isEmpty) return const SizedBox();
    final (w, h) = box;
    return ImageViewWidget(
      url: url,
      width: w,
      height: h,
      boxFit: boxFit ?? BoxFit.contain,
      radius: 20,
    );
  }
}

double? _size(Object? v) => v is num ? v.toDouble() : null;

final PlaceWidgetBuilder _vipBadgeBuilder = (context, args) => VipBadge(
      image: args['image'] as String?,
      width: _size(args['width']),
      height: _size(args['height']),
      aspect: _size(args['aspect']),
      boxFit: args['boxFit'] as BoxFit?,
    );

/// What the vip feature puts in the `vip.badge` place.
final PlaceEntry vipBadgeEntry = PlaceEntry(
  id: 'vip',
  feature: 'vip',
  data: {'builder': _vipBadgeBuilder},
);
