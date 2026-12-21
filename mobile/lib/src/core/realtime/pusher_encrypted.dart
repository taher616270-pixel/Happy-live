import 'dart:convert';

import 'package:pinenacl/x25519.dart';

/// Decrypts one event payload of a `private-encrypted-` Pusher channel.
///
/// The wire form is `{"nonce": "<base64>", "ciphertext": "<base64>"}` where
/// the ciphertext is a NaCl secretbox (XSalsa20-Poly1305) of the JSON text,
/// keyed by the `shared_secret` (base64) the authorizer returned for the
/// channel. The native plugin does this itself; the web port uses this.
/// Returns the plaintext JSON text, or null when it cannot be opened.
String? decryptPusherEncrypted(String sharedSecretBase64, dynamic data) {
  try {
    final body = data is String ? jsonDecode(data) : data;
    if (body is! Map) return null;
    final nonce = body['nonce'];
    final ciphertext = body['ciphertext'];
    if (nonce is! String || ciphertext is! String) return null;
    final box = SecretBox(Uint8List.fromList(base64Decode(sharedSecretBase64)));
    final plain = box.decrypt(
      ByteList(base64Decode(ciphertext)),
      nonce: Uint8List.fromList(base64Decode(nonce)),
    );
    return utf8.decode(plain);
  } catch (_) {
    return null;
  }
}
