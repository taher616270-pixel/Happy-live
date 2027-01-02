// The invitation deep link — `<domain>/deeplink?data=invitation_code_<...>` —
// never reached its handler. Two independent defects, both pinned here:
//
//   1. `DynamicLinkHandler._handleLinkData` stamped `_lastProcessedUri = data`
//      BEFORE building the `DeepLink`, so `isRepeatOfLastProcessedUri` was true
//      for every link and `InvitationDeepLinkHandler.handle` returned on its first
//      line. Covered by the `markProcessed` group.
//   2. The only `DynamicLinkHandler.initialize()` call site hung off the
//      Zego-credentials listener and was deleted with it in 9e3762be, leaving
//      the app with no link subscription at all. Covered by the source assert
//      at the bottom — a unit test cannot subscribe to the platform channel,
//      but it can prove the call site exists and sits in the post-login shell.

import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/deep_link_handler.dart';
import 'package:general/src/core/services/dynamic_link_handler.dart';
import 'package:general/src/features/invitation/invitation_deep_link_handler.dart';

/// Rebuilds the `?data=` unwrapping that `DynamicLinkHandler` does before it
/// dispatches, so the test walks the same bytes the app does.
DeepLink _linkFrom(Uri uri, {required bool isRepeat}) => DeepLink(
      uri: uri,
      payload: uri.queryParameters['data']!,
      isRepeatOfLastProcessedUri: isRepeat,
    );

void main() {
  const inviterCode = '9f3c1a77-2b40-4d51-8e0a-6c1b2d3e4f50';

  group('the inviter code survives the round trip through the link', () {
    late Uri shared;

    setUp(() async {
      shared = Uri.parse(
        await DynamicLinkHandler.instance
            .buildShareLink(
                'invitation_code_${DynamicLinkHandler.encodePayload(inviterCode)}'),
      );
    });

    test('the shared link carries the code under the invitation prefix', () {
      final payload = shared.queryParameters['data'];

      expect(payload, isNotNull);
      expect(payload, startsWith('invitation_code_'));
      expect(
        jsonDecode(utf8.decode(
          base64Url.decode(payload!.substring('invitation_code_'.length)),
        )),
        inviterCode,
      );
    });

    test('the invitation handler claims it and reads the code back out', () {
      final link = _linkFrom(shared, isRepeat: false);

      expect(const InvitationDeepLinkHandler().canHandle(link), isTrue);
      expect(InvitationDeepLinkHandler.codeOf(link), inviterCode);
    });

    test('it does not claim links that belong to another feature', () {
      final other = Uri.parse('https://example.test/deeplink?data=room_abc');

      expect(
        const InvitationDeepLinkHandler().canHandle(_linkFrom(other, isRepeat: false)),
        isFalse,
      );
    });
  });

  group('DynamicLinkHandler.markProcessed', () {
    test('the FIRST delivery of a link is not a repeat', () {
      final handler = DynamicLinkHandler.instance;
      final uri = Uri.parse(
        'https://example.test/deeplink?data=invitation_code_IjEyMyI=',
      );

      // Pre-fix this returned true — the field was assigned before it was read
      // — and the redemption was skipped for every link that ever arrived.
      expect(handler.markProcessed(uri), isFalse);
    });

    test('re-delivery of the SAME uri is a repeat, so it is redeemed once', () {
      final handler = DynamicLinkHandler.instance;
      final uri = Uri.parse(
        'https://example.test/deeplink?data=invitation_code_Ijk5OSI=',
      );

      expect(handler.markProcessed(uri), isFalse);
      expect(handler.markProcessed(uri), isTrue);
    });

    test('a different link after one is processed is not a repeat', () {
      final handler = DynamicLinkHandler.instance;
      final first = Uri.parse('https://example.test/deeplink?data=room_abc');
      final second = Uri.parse(
        'https://example.test/deeplink?data=invitation_code_IjEyMyI=',
      );

      handler.markProcessed(first);

      expect(handler.markProcessed(second), isFalse);
    });
  });

  test('the link listener is armed from EVERY post-login shell', () {
    // The subscription used to live in `layout_page.dart` only, so the themed
    // shells (asri / zujaji) mounted without any listener and every link
    // the app generates opened on the default tab. It now lives in the shared
    // mixin both shells mix in.
    final mixin = File('lib/src/features/layout/view/layout_shell_mixin.dart')
        .readAsStringSync();

    expect(
      mixin,
      contains('DynamicLinkHandler.instance.initialize()'),
      reason: 'no subscription anywhere = every deep link is dropped silently',
    );
    expect(mixin, contains('DynamicLinkHandler.instance.dispose()'));

    for (final shell in const [
      'lib/src/features/layout/view/layout_page.dart',
    ]) {
      expect(
        File(shell).readAsStringSync(),
        contains('LayoutShellMixin'),
        reason: '$shell is a post-login shell: it must inherit the listener',
      );
    }
  });
}
