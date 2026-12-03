import 'package:general/src/core/base/places.dart';

/// One entry of a catalog a feature keeps on the phone and other screens look
/// up by id (a worn item's picture and how to draw it). The base knows the
/// shape only: which catalogs exist, and what their ids mean, is the feature's.
class CatalogItem {
  const CatalogItem({
    required this.id,
    required this.image,
    this.imageType = '',
    this.isHalf = false,
    this.keyJson = const <String, dynamic>{},
  });

  final int id;
  final String image;
  final String imageType;

  /// The item leaves what is under it visible instead of covering it.
  final bool isHalf;

  /// Extra values the item carries (the lines it draws its text on).
  final Map<String, dynamic> keyJson;
}

/// The catalogs by name. A screen asks [find] and gets null when nobody keeps
/// that catalog (the feature is not installed) or the id is not in it.
abstract final class CatalogLookup {
  const CatalogLookup._();

  static const String place = 'catalog.lookup';

  /// The owner fills the catalog [name]: [find] reads what the phone holds,
  /// [refresh] downloads the current list (for a miss), [findByImage] is the
  /// reverse lookup of a picture.
  static void provide(
    String name, {
    required CatalogItem? Function(int id) find,
    CatalogItem? Function(String image)? findByImage,
    Future<List<CatalogItem>> Function()? refresh,
    String? feature,
  }) =>
      Places.register(
        place,
        PlaceEntry(id: name, feature: feature, data: {
          'find': find,
          if (findByImage != null) 'findByImage': findByImage,
          if (refresh != null) 'refresh': refresh,
        }),
      );

  static CatalogItem? find(String name, int id) {
    if (id <= 0) return null;
    return Places.entry(place, name)
        ?.get<CatalogItem? Function(int)>('find')
        ?.call(id);
  }

  static CatalogItem? findByImage(String name, String image) => Places.entry(
          place, name)
      ?.get<CatalogItem? Function(String)>('findByImage')
      ?.call(image);

  /// The current list from the server, or empty when nobody can fetch it.
  static Future<List<CatalogItem>> refresh(String name) async {
    final fetch = Places.entry(place, name)
        ?.get<Future<List<CatalogItem>> Function()>('refresh');
    return fetch == null ? const <CatalogItem>[] : await fetch();
  }

  /// [find], and on a miss the fresh list's entry.
  static Future<CatalogItem?> findOrRefresh(String name, int id) async {
    final cached = find(name, id);
    if (cached != null || id <= 0) return cached;
    for (final item in await refresh(name)) {
      if (item.id == id) return item;
    }
    return null;
  }
}
