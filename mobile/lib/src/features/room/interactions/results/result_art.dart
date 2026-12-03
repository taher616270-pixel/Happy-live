import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/room/room_assets.dart';

/// The art of a free game (`dice`, `rps`) from the images fetched before,
/// asked through the `games.cache` place. While nothing was fetched (or the
/// place has no art for [key]) the game's own picture shipped with the app
/// stands in, so a result never waits on a spinner for art that may never come.
String? freeGameArt(String key) =>
    Places.read<String? Function(String)>('games.cache', 'art')?.call(key) ?? _shippedArt[key];

/// True for the picture shipped with the app (an asset path), false for art fetched from the server.
bool isShippedArt(String art) => _shippedArt.containsValue(art);

final Map<String, String> _shippedArt = {
  'dice': RoomAssets.dices,
  'rps': RoomAssets.rpsGameIcon,
};
