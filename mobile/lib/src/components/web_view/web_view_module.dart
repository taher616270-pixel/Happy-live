import 'package:flutter/material.dart';
import 'package:general/src/components/web_view/web_view_events.dart';
import 'package:general/src/components/web_view/web_view_routes.dart';
import 'package:general/src/core/base/feature_module.dart';
import 'package:get_it/get_it.dart';
import 'package:webview_flutter/webview_flutter.dart';

/// Answers the route of the in-app web page, the one the features that show an H5 page push.
class WebViewModule implements FeatureModule {
  @override
  void registerDependencies(GetIt di) {}

  @override
  Route<dynamic>? generateRoute(RouteSettings settings) {
    if (settings.name != WebViewRoutes.page) return null;
    final args = settings.arguments as Map<String, dynamic>;
    return MaterialPageRoute(
      settings: settings,
      builder: (_) => WebViewEvents(
        url: args['url'] as String,
        type: args['type'] as String,
        needLoading: args['needLoading'] ?? true,
        preloadedController: args['preloadedController'] as WebViewController?,
      ),
    );
  }
}
