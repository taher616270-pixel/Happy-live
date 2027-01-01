import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/features/vip/data/models/vip_catalog_model.dart';
import 'package:general/src/features/vip/vip_colors.dart';

/// A level's colours come from the server with the level; a level without them takes the kit's role colours.
void main() {
  test('the colours the list sends reach the look', () {
    final level = VipCatalogModel.fromJson({
      'id': 1,
      'level': 3,
      'bg_color': '#112233',
      'gold_color': '#778899',
      'gold_light_color': '#AABBCC',
    });
    final look = VipLevelLook(level.colors);
    expect(look.background.toARGB32(), 0xFF112233);
    expect(look.gold.toARGB32(), 0xFF778899);
    expect(look.buttonGradient.map((c) => c.toARGB32()), [0xFFAABBCC, 0xFF778899]);
  });

  test('a bar colour an older server still sends is not read: the bottom bar is the scrim role, nothing paints it from the list', () {
    const painted = {'id': 1, 'level': 3, 'bg_color': '#112233', 'gold_color': '#778899', 'gold_light_color': '#AABBCC'};
    final without = VipCatalogModel.fromJson(painted);
    final withBar = VipCatalogModel.fromJson({...painted, 'bar_color': '#445566'});
    expect(withBar.colors, without.colors);
  });

  test('a level with empty colours takes the role colours and never throws', () {
    final level = VipCatalogModel.fromJson({'id': 2, 'level': 4, 'bg_color': '', 'gold_color': null});
    final look = VipLevelLook(level.colors);
    expect(level.colors.background, '');
    expect(look.background.a, 1.0);
    expect(look.buttonGradient, hasLength(2));
  });
}
