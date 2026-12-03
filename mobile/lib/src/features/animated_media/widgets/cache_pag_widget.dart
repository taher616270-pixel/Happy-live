import 'package:flutter/widgets.dart';
import 'package:general/src/core/utils/asset_origin.dart';
import 'package:general/src/core/constants/end_points.dart';
import 'package:general/src/core/utils/methods.dart';

/// Draws a `.pag` animation. The player lives in `features/pag`; that feature
/// installs it here when its module registers, so `core` never imports it.
typedef PagPlayerBuilder = Widget Function({
  required String url,
  double? width,
  double? height,
  required bool loop,
  Widget? fallback,
});

class PagPlayerHook {
  PagPlayerHook._();

  static PagPlayerBuilder? builder;
}

/// A PAG product animation. With no player installed (feature removed from the
/// build) or when the file cannot be played, it draws [fallback] and says why
/// in the log - never a silent blank.
class CachePagWidget extends StatelessWidget {
  const CachePagWidget({
    super.key,
    required this.url,
    this.width,
    this.height,
    this.loop = true,
    this.fallback,
  });

  final String url;
  final double? width;
  final double? height;
  final bool loop;
  final Widget? fallback;

  @override
  Widget build(BuildContext context) {
    if (!AssetOrigin.isTrusted(EndPoints.getImage(url))) {
      Methods.printLog('PAG: refused a file from a foreign host ($url)');
      return fallback ?? const SizedBox.shrink();
    }
    final build = PagPlayerHook.builder;
    if (build == null) {
      Methods.printLog('PAG: no player installed, showing fallback ($url)');
      return fallback ?? const SizedBox.shrink();
    }
    return build(
      url: url,
      width: width,
      height: height,
      loop: loop,
      fallback: fallback,
    );
  }
}
