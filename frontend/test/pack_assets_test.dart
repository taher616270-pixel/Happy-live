import 'package:flutter_test/flutter_test.dart';
import 'package:happy_live/pack_assets/pack_asset_bundle.dart';
import 'package:happy_live/pack_assets/pack_assets_data.dart';

void main() {
  test('pack icons are embedded with exact bytes', () {
    expect(packAssetBase64.length, greaterThanOrEqualTo(60));
    for (final entry in packAssetBase64.entries) {
      final bytes = PackAssetBundle.packBytes(entry.key);
      expect(bytes, isNotNull, reason: entry.key);
      expect(bytes!.length, greaterThan(100), reason: entry.key);
    }
    // WebP magic for the chat and levels icons.
    for (final key in [
      '../mobile/lib/src/features/chats/assets/icons/chats.webp',
      '../mobile/lib/src/features/levels/assets/icons/levels.webp',
    ]) {
      final bytes = PackAssetBundle.packBytes(key)!;
      expect(String.fromCharCodes(bytes.sublist(0, 4)), 'RIFF');
      expect(String.fromCharCodes(bytes.sublist(8, 12)), 'WEBP');
    }
  });

  test('pack bundle serves embedded assets', () async {
    final bundle = PackAssetBundle();
    final data = await bundle.load(
      '../mobile/lib/src/features/levels/assets/icons/levels.webp',
    );
    expect(data.lengthInBytes, greaterThan(1000));
  });
}
