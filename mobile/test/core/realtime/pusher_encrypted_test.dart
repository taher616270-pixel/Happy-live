import 'dart:convert';
import 'dart:typed_data';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/realtime/pusher_encrypted.dart';
import 'package:pinenacl/x25519.dart';

void main() {
  test('decrypts a private-encrypted- payload (secretbox round trip)', () {
    final secret = Uint8List.fromList(List.generate(32, (i) => i + 1));
    final nonce = Uint8List.fromList(List.generate(24, (i) => 200 - i));
    const plain = '{"message":"hello"}';
    final encrypted =
        SecretBox(secret).encrypt(utf8.encode(plain), nonce: nonce);
    final wire = jsonEncode({
      'nonce': base64Encode(nonce),
      'ciphertext': base64Encode(encrypted.cipherText.toList()),
    });
    expect(decryptPusherEncrypted(base64Encode(secret), wire), plain);
  });

  test('returns null for a payload it cannot open', () {
    expect(decryptPusherEncrypted(base64Encode(List.filled(32, 1)), '{}'),
        isNull);
    expect(decryptPusherEncrypted('not-base64', 'nope'), isNull);
  });
}
