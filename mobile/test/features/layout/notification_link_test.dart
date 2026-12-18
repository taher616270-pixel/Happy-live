import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/features/layout/notifications/notification_detail_screen.dart';

void main() {
  test('only an http or https link with a host is a link of a notification', () {
    expect(isWebLink('https://example.com/a?b=1'), isTrue);
    expect(isWebLink(' http://example.com '), isTrue);
    expect(isWebLink(''), isFalse);
    expect(isWebLink('javascript:alert(1)'), isFalse);
    expect(isWebLink('tel:+201000000000'), isFalse);
    expect(isWebLink('mailto:a@b.co'), isFalse);
    expect(isWebLink('intent://scan/#Intent;scheme=zxing;end'), isFalse);
    expect(isWebLink('https://'), isFalse);
    expect(isWebLink('not a url'), isFalse);
  });
}
