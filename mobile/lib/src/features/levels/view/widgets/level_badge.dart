import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/widgets/image_view_widget.dart';

/// The level badge image. Other features draw it through the `levels.badge`
/// place (args: `image` String, `width` and `height` num, `boxFit` BoxFit).
class LevelBadge extends StatelessWidget {
  const LevelBadge({super.key, this.image, this.boxFit, this.height, this.width});

  final String? image;
  final BoxFit? boxFit;
  final double? height;
  final double? width;

  @override
  Widget build(BuildContext context) {
    final url = image ?? '';
    if (url.isEmpty) return const SizedBox();
    return ImageViewWidget(
      url: url,
      width: width ?? 40.w,
      height: height ?? 30.h,
      boxFit: boxFit ?? BoxFit.contain,
      radius: 20,
    );
  }
}

double? _size(Object? v) => v is num ? v.toDouble() : null;

final PlaceWidgetBuilder _levelBadgeBuilder = (context, args) => LevelBadge(
      image: args['image'] as String?,
      width: _size(args['width']),
      height: _size(args['height']),
      boxFit: args['boxFit'] as BoxFit?,
    );

/// What the levels feature puts in the `levels.badge` place.
final PlaceEntry levelsBadgeEntry = PlaceEntry(
  id: 'levels',
  feature: 'levels',
  data: {'builder': _levelBadgeBuilder},
);
