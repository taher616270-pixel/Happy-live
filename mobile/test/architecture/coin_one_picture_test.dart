import 'dart:convert';
import 'dart:io';

import 'package:crypto/crypto.dart';
import 'package:flutter_test/flutter_test.dart';

import 'arch_scope.dart';

/// The coin (the currency) is ONE picture: the one the admin uploads in the wallet settings, else the wallet's one baked default
/// (`CoinIcon`, `lib/src/features/wallet/presentation/coin_icon.dart`; a screen of another feature asks for it with the place
/// `wallet.coin_icon`). Nothing outside the wallet brings a coin picture of its own, draws a coin from a bundled file, or names a fallback
/// coin: that is how the app came to show seven different coins, and why a new admin image did not reach every screen.
///
/// Every place that still does is in the baseline with its count (`<path>#<what>`); a place may only do less, a place not in the baseline
/// does none, and the baseline must be lowered when a place stops (`UPDATE_COIN_BASELINE=1 flutter test <this file>`: it only goes down).
const _baselinePath = 'test/architecture/coin_one_picture_baseline.json';
const _wallet = 'lib/src/features/wallet/';

/// What counts, by name. Each is a way to show a coin that is not the one picture.
final _drawsOfCoin = <String, RegExp>{
  // an image drawn straight from a bundled file whose name or getter says coin
  'bundled-coin-drawn': RegExp(r'''(?:Image\.asset|AssetImage|SvgPicture\.asset)\s*\(\s*[^,)]*[cC]oin'''),
  // a fallback picture handed to the coin place (read by nobody now: the wallet ignores it)
  'coin-fallback-arg': RegExp(r'''['"](?:fallbackAsset|fallbackKind)['"]\s*:'''),
  // a coin kind asked of the wallet's named pictures (the coin is not a named picture)
  'coin-kind-arg': RegExp(r'''['"]kind['"]\s*:\s*['"](?:coin|coinsIcon|coinsVip)['"]'''),
  // the server's coin file named in the app (the app reads it only through CoinIcon)
  'coin-file-named': RegExp(r'''['"][^'"\n]*\bcoin\.png['"]'''),
  // a material icon standing for the currency
  'currency-icon': RegExp(r'Icons\.(?:monetization_on|paid|savings|toll|generating_tokens|currency_[a-z_]+)'),
};

/// Every coin the app ever baked (md5 of the file): a copy under ANY name is a second coin, so the name does not have to say coin. The
/// default the wallet ships now is added at run time (a copy of it somewhere else is a second coin too).
const _knownCoins = {
  'de2e0c029bb6b5c4f88ea253f82af43d', // the old default (T)
  '3a527345f14f2b0b4e02dd34cb231e0f', // cat
  'a168fd5f7ec1a678ead9edb6e1c01371', // crown
  '04d14e4797574d0a198cd85b68a50608', // G
  '83a0ca77a41d66257e2f35c3a6c79c64', // star
  '9cec2debddca837e1f88e27d767aff5b', // outline
  '86cc03680b36ac2dfa84d288ef36c806', // star on a badge
};

String _md5(File f) => md5.convert(f.readAsBytesSync()).toString();

Set<String> _coinHashes() => {
      ..._knownCoins,
      if (File('${_wallet}assets/icons/coin.png').existsSync()) _md5(File('${_wallet}assets/icons/coin.png')),
    };

/// `static String get name => "lib/...png"` (or a `static const`) whose file is a known coin: the names a screen draws it by.
final _assetGetter = RegExp(r'''static\s+(?:const\s+)?String\s+(?:get\s+)?(\w+)\s*(?:=>|=)\s*['"]([^'"]+)['"]''');
final _drawsAsset = RegExp(r'''(?:Image\.asset|AssetImage|SvgPicture\.asset)\s*\(\s*([^,)]*)''');

/// The getter names (and literal paths) of the coin pictures, found by the HASH of the file they name, whatever it is called.
Set<String> _coinNames(Iterable<File> dartFiles, Set<String> hashes) {
  final out = <String>{};
  for (final f in dartFiles) {
    for (final m in _assetGetter.allMatches(f.readAsStringSync())) {
      final file = File(m.group(2)!);
      if (file.existsSync() && hashes.contains(_md5(file))) {
        out
          ..add(m.group(1)!)
          ..add(m.group(2)!);
      }
    }
  }
  return out;
}

int _drawsOf(String code, Set<String> names) {
  var n = 0;
  for (final m in _drawsAsset.allMatches(code)) {
    final arg = m.group(1)!;
    if (names.any((name) => RegExp('(?:^|[^A-Za-z0-9_])${RegExp.escape(name)}(?![A-Za-z0-9_])').hasMatch(arg))) n++;
  }
  return n;
}

bool _isImage(String path) => RegExp(r'\.(png|webp|jpe?g|svg|gif)$', caseSensitive: false).hasMatch(path);

String _p(FileSystemEntity f) => f.path.replaceAll(r'\', '/');

Map<String, int> _count() {
  final out = <String, int>{};
  final hashes = _coinHashes();
  final all = Directory('lib').listSync(recursive: true).whereType<File>().toList();
  final names = _coinNames(all.where((f) => f.path.endsWith('.dart')), hashes);
  for (final entity in all) {
    final path = _p(entity);
    if (path.startsWith(_wallet)) continue;
    final name = path.split('/').last.toLowerCase();
    // a second coin FILE (family medals are ranks, not coins: they are not named for one)
    if (_isImage(path) && name.contains('coin') && !name.contains('family_coin')) {
      out['$path#coin-file'] = 1;
      continue;
    }
    // a known coin under a name that does not say coin
    if (_isImage(path) && hashes.contains(_md5(entity))) {
      out['$path#coin-file-by-hash'] = 1;
      continue;
    }
    if (!path.endsWith('.dart')) continue;
    final code = entity.readAsLinesSync().where((l) => !l.trimLeft().startsWith('//')).join('\n');
    for (final e in _drawsOfCoin.entries) {
      final n = e.value.allMatches(code).length;
      if (n > 0) out['$path#${e.key}'] = n;
    }
    final byHash = _drawsOf(code, names);
    if (byHash > 0) out['$path#known-coin-drawn'] = byHash;
  }
  return out;
}

void main() {
  test('the detector sees each way of showing another coin', () {
    expect(_drawsOfCoin['bundled-coin-drawn']!.hasMatch('Image.asset(GiftAssets.coinIcon, width: 4)'), isTrue);
    expect(_drawsOfCoin['bundled-coin-drawn']!.hasMatch('Image.asset(ChargeKingArt.coin)'), isTrue);
    expect(_drawsOfCoin['bundled-coin-drawn']!.hasMatch('Image.asset(GiftAssets.box)'), isFalse);
    expect(_drawsOfCoin['coin-fallback-arg']!.hasMatch("args: {'fallbackAsset': X.coin}"), isTrue);
    expect(_drawsOfCoin['coin-kind-arg']!.hasMatch("{'kind': 'coinsVip', 'scale': 20}"), isTrue);
    expect(_drawsOfCoin['coin-kind-arg']!.hasMatch("{'kind': 'diamondIcon'}"), isFalse);
    expect(_drawsOfCoin['coin-file-named']!.hasMatch("static const coinImage = 'coin.png';"), isTrue);
    expect(_drawsOfCoin['currency-icon']!.hasMatch('Icon(Icons.monetization_on)'), isTrue);
  });

  test('a coin whose name does not say coin is found by its bytes and by the getter that names it', () {
    final dir = Directory.systemTemp.createTempSync('coin_ratchet_');
    try {
      final img = File('${dir.path}/shiny.png')..writeAsBytesSync([1, 2, 3, 4]);
      final path = img.path.replaceAll('\\', '/');
      final dart = File('${dir.path}/a.dart')..writeAsStringSync('abstract final class A { static String get shiny => "$path"; }');
      final names = _coinNames([dart], {_md5(img)});
      expect(names, contains('shiny'));
      expect(_drawsOf('Image.asset(A.shiny, width: 3)', names), 1);
      expect(_drawsOf('AssetImage(A.shinyOther)', names), 0);
      expect(_drawsOf('Image.asset(A.box)', names), 0);
    } finally {
      dir.deleteSync(recursive: true);
    }
  });

  test('no coin picture outside the wallet except the baseline, and only fewer', tags: 'monorepo-only', () {
    final now = _count();
    final file = File(_baselinePath);
    final base = file.existsSync()
        ? (jsonDecode(file.readAsStringSync()) as Map<String, dynamic>).map((k, v) => MapEntry(k, v as int))
        : <String, int>{};

    if (Platform.environment['UPDATE_COIN_BASELINE'] == '1') {
      final next = <String, int>{
        for (final e in now.entries)
          if (base.isEmpty || base[e.key] != null) e.key: base.isEmpty ? e.value : (e.value < base[e.key]! ? e.value : base[e.key]!),
      };
      file.writeAsStringSync('${const JsonEncoder.withIndent('  ').convert(Map.fromEntries(next.entries.toList()..sort((a, b) => a.key.compareTo(b.key))))}\n');
      return;
    }

    final grew = [
      for (final e in now.entries)
        if (e.value > (base[e.key] ?? 0)) '${e.key}: ${e.value} (baseline ${base[e.key] ?? 0})',
    ];
    expect(ArchScope.fromEnvironment().mine(grew), isEmpty, reason: 'show the coin with CoinIcon (place `wallet.coin_icon`): one picture, the panel\'s; no coin file, fallback or Icon of your own');

    final lower = [
      for (final e in base.entries)
        if (e.value > (now[e.key] ?? 0)) '${e.key}: baseline ${e.value}, now ${now[e.key] ?? 0}',
    ];
    expect(ArchScope.fromEnvironment().paidOff(lower), isEmpty, reason: 'good: lower the baseline with UPDATE_COIN_BASELINE=1 flutter test test/architecture/coin_one_picture_test.dart');
  });
}
