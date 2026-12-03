import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/feature_module.dart';
import 'package:general/src/core/constants/end_points.dart';
import 'package:general/src/features/animated_media/widgets/cache_pag_widget.dart';
import 'package:get_it/get_it.dart';

import 'pag_source.dart';
import 'pag_view.dart';

/// Plugs the PAG player into `core`'s [CachePagWidget] slot. Removing this
/// module from `app_modules.dart` leaves every `.pag` animation on its
/// fallback (logged) and the build intact.
class PagModule implements FeatureModule {
  @override
  void registerDependencies(GetIt di) {
    PagPlayerHook.builder = pagPlayerBuilder;
  }

  @override
  Route<dynamic>? generateRoute(RouteSettings settings) => null;
}

Widget pagPlayerBuilder({
  required String url,
  double? width,
  double? height,
  required bool loop,
  Widget? fallback,
}) =>
    PagView(
      source: PagSource.resolve(url: EndPoints.getImage(url)),
      width: width,
      height: height,
      loop: loop,
      fallback: fallback,
    );
