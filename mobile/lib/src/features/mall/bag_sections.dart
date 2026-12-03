import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/mall/mall_end_points.dart';

/// The place a feature fills to add a section to the bag: the entry's id is the feature's slug (the same one it offers to the server's
/// BagSections), `order` is where the tab goes after the store's own, and its data `title` is the translation key of the tab's name.
/// Its data `onTap` (optional, a [BagSectionItemTap]) is what a tap on one of the section's rows does (wear, take off, send, open a page):
/// a row of a section without it stays plain text. The bag reads this place and knows no feature.
const String bagSectionPlace = 'mall.bag_section';

/// The place a feature fills to draw the rows of its own bag section. The entry's id is the section's slug; its data `row` is a [BagSectionRowBuilder].
/// A section nobody drew (no entry, or `row` answers null) keeps the plain list row. The bag names no feature.
const String bagSectionRowPlace = 'bag.section_row';

/// Args of `row`: `slug`, `id` (int), `name`, `image`, `expires_at` (String?), `item` (the item's whole json as the server sent it, passed on untouched: the feature reads its own fields from it) and `onTap` (a [VoidCallback], null when the section has no tap).
typedef BagSectionRowBuilder = Widget? Function(BuildContext context, Map<String, Object?> args);

typedef BagSectionItemTap = void Function(BuildContext context, BagSectionItem item);

class BagSectionSpec {
  const BagSectionSpec({required this.slug, required this.title, required this.order, this.onTap, this.wareType});

  final String slug;
  final String title;
  final int order;
  final BagSectionItemTap? onTap;

  /// The ware type of the kind the feature sells in the store (its entry's data `wareType`). With it the section takes the kind's place in the
  /// store's order; without it the section goes after every tab, by [order].
  final int? wareType;
}

List<BagSectionSpec> bagSectionSpecs() => [
      for (final entry in Places.entries(bagSectionPlace))
        BagSectionSpec(
          slug: entry.id,
          title: entry.get<String>('title') ?? entry.id,
          order: entry.order,
          onTap: entry.get<BagSectionItemTap>('onTap'),
          wareType: entry.get<int>('wareType'),
        ),
    ];

class BagSectionItem {
  const BagSectionItem({required this.id, required this.name, required this.image, this.expiresAt, this.raw = const {}});

  final int id;
  final String name;
  final String image;
  final String? expiresAt;

  /// The item as the server sent it, every field.
  final Map<String, dynamic> raw;

  factory BagSectionItem.fromJson(Map<String, dynamic> json) => BagSectionItem(
        id: (json['id'] as num?)?.toInt() ?? 0,
        name: '${json['name'] ?? ''}',
        image: '${json['image'] ?? ''}',
        expiresAt: json['expires_at'] as String?,
        raw: json,
      );
}

/// The items of every open section, by slug (the server leaves out the sections of a feature that is closed).
Future<Map<String, List<BagSectionItem>>> fetchBagSections() async {
  final response = await di<DioFactory>().get(MallEndPoints.bagSections);
  final rows = (response.data['data'] as List<dynamic>?) ?? const <dynamic>[];
  return {
    for (final row in rows)
      '${row['slug']}': [
        for (final item in (row['items'] as List<dynamic>? ?? const <dynamic>[]))
          BagSectionItem.fromJson(item as Map<String, dynamic>),
      ],
  };
}
