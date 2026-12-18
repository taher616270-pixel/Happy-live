import 'dart:async';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/services/dynamic_link_handler.dart';

/// A share link (`https://<host>/deeplink?data=item_...`)
/// opened with the app CLOSED showed "Not Found - Route https://... not found".
///
/// Why: on Android the engine turns the launch intent's URL into the Navigator's
/// initial route name, and that outranks `MaterialApp.initialRoute`
/// (`WidgetsApp._initialRouteName`). `RouteGenerator.onGenerateRoute` had no
/// route called "https://app.example.com/deeplink?data=...", hence Not Found,
/// and the splash that boots the app never ran. With the app open the same link
/// worked because only app_links' stream handled it.
///
/// app_links already hands the launch link to its FIRST listener
/// (`AppLinksPlugin.onListen`), and `DynamicLinkHandler.initialize()` is that
/// listener once the layout shell mounts. So the fix is to stop the engine from
/// also routing the URL, and to never treat a URL as a route name.
void main() {
  const itemLink =
      'https://app.example.com/deeplink?data=item_IjI0MSI';

  group('DynamicLinkHandler', () {
    late StreamController<Uri> platform;
    var listens = 0;

    /// What app_links does on Android: the launch link is delivered to the
    /// first listener, later links as they arrive.
    void wirePlatform({Uri? launchLink}) {
      listens = 0;
      platform = StreamController<Uri>(
        onListen: () {
          listens++;
          if (launchLink != null && listens == 1) {
            scheduleMicrotask(() => platform.add(launchLink));
          }
        },
      );
      DynamicLinkHandler.instance.linkStreamFactory = () => platform.stream;
    }

    tearDown(() async {
      DynamicLinkHandler.instance.dispose();
      DynamicLinkHandler.instance.linkStreamFactory = null;
      await platform.close();
    });

    test('COLD start: the launch link is consumed once the shell subscribes',
        () async {
      final launch = Uri.parse(itemLink);
      wirePlatform(launchLink: launch);

      // Nothing happened while the app was booting (no listener yet).
      expect(DynamicLinkHandler.instance.markProcessed(Uri.parse('x:')), isFalse);

      await DynamicLinkHandler.instance.initialize(); // layout shell mounted
      await Future<void>.delayed(Duration.zero);
      await Future<void>.delayed(Duration.zero);

      expect(DynamicLinkHandler.instance.isListening, isTrue);
      expect(DynamicLinkHandler.instance.markProcessed(launch), isTrue,
          reason: 'the launch link must have been handled on subscribe');
    });
  });
}
