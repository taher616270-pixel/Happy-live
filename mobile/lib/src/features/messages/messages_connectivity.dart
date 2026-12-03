import 'dart:io';

import 'package:flutter/foundation.dart' show visibleForTesting;

/// The name lookup behind [isCheckInternet]; a test puts one that answers or fails without the real network.
@visibleForTesting
Future<List<InternetAddress>> Function(String host) internetLookup = InternetAddress.lookup;

Future<bool> isCheckInternet() async {
  try {
    final result = await internetLookup('google.com');
    return result.isNotEmpty && result[0].rawAddress.isNotEmpty;
  } on SocketException catch (_) {
    return false;
  }
}
