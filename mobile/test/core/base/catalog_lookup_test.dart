import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/catalog_lookup.dart';
import 'package:general/src/core/base/places.dart';

void main() {
  tearDown(Places.clear);

  test('nobody keeps the catalog: every question is answered empty', () async {
    expect(CatalogLookup.find('frames', 7), isNull);
    expect(CatalogLookup.findByImage('frames', 'a.png'), isNull);
    expect(await CatalogLookup.refresh('frames'), isEmpty);
    expect(await CatalogLookup.findOrRefresh('frames', 7), isNull);
  });

  test('after provide the owner answers by id, by picture, and from the fresh list', () async {
    const known = CatalogItem(id: 7, image: 'a.png', imageType: 'svga', isHalf: true);
    const fresh = CatalogItem(id: 9, image: 'b.png');
    CatalogLookup.provide(
      'frames',
      find: (id) => id == 7 ? known : null,
      findByImage: (image) => image == 'a.png' ? known : null,
      refresh: () async => [known, fresh],
    );
    expect(CatalogLookup.find('frames', 7), same(known));
    expect(CatalogLookup.find('frames', 9), isNull);
    expect(CatalogLookup.findByImage('frames', 'a.png'), same(known));
    expect(await CatalogLookup.findOrRefresh('frames', 9), same(fresh));
    expect(await CatalogLookup.findOrRefresh('frames', 11), isNull);
    expect(CatalogLookup.find('other', 7), isNull, reason: 'a catalog is asked by its own name');
  });

  test('an id of zero or less is never looked up, not even on the fresh list', () async {
    var asked = 0;
    CatalogLookup.provide('frames', find: (id) {
      asked++;
      return const CatalogItem(id: 0, image: 'x');
    }, refresh: () async {
      asked++;
      return const [CatalogItem(id: 0, image: 'x')];
    });
    expect(CatalogLookup.find('frames', 0), isNull);
    expect(await CatalogLookup.findOrRefresh('frames', -1), isNull);
    expect(asked, 0);
  });
}
