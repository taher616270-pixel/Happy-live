import 'package:general/src/components/utd_stream/catalog_lookup.dart';
import 'package:general/src/core/index.dart';

/// The profile-frame wares (type 28) the card can draw, looked up by id.
///
/// The list is cached on the device and only re-fetched when the server's
/// app-check says it changed. A frame bought or added since then is missing
/// from the cache, and the card used to draw nothing for it (app#756). A miss
/// now fetches the list once, so the frame appears without reinstalling.
class ProfileFrameCatalog {
  ProfileFrameCatalog._();

  /// Fetches the current list from the server (tests replace it).
  static Future<List<CatalogItem>> Function() fetchFresh =
      () => CatalogLookup.refresh(_catalog);

  static const String _catalog = 'profile_frame';

  static CatalogItem? find(String id) {
    final number = int.tryParse(id);
    return number == null ? null : CatalogLookup.find(_catalog, number);
  }

  /// [find], and on a miss the fresh list's entry. Null when the frame is not
  /// a ware the server knows, or the server cannot be reached.
  static Future<CatalogItem?> findOrRefresh(String id) async {
    final cached = find(id);
    if (cached != null || id.isEmpty || id == '0') return cached;
    try {
      for (final frame in await fetchFresh()) {
        if (frame.id.toString() == id) return frame;
      }
    } catch (e) {
      Methods.printLog('Profile frame $id: refresh failed ($e)');
    }
    Methods.printLog('Profile frame $id is not in the frame list');
    return null;
  }
}
