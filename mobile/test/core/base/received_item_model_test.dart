import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/model/received_item_model.dart';

void main() {
  test('reads the count and the item under the key the caller names', () {
    final row = ReceivedItemModel.fromJson({
      'num': '12',
      'gift': {'img': 'g.png', 'name': 'Rose'},
    }, itemKey: 'gift');
    expect(row.num, '12');
    expect(row.data.img, 'g.png');
    expect(row.data.name, 'Rose');
  });

  test('another key is another item: the key is the caller\'s', () {
    final json = {'num': '3', 'gift': {'img': 'g.png', 'name': 'Rose'}, 'frame': {'img': 'f.png', 'name': 'Gold'}};
    expect(ReceivedItemModel.fromJson(json, itemKey: 'frame').data.name, 'Gold');
  });

  test('a row with no item, or an item of the wrong shape, reads empty and does not throw', () {
    expect(ReceivedItemModel.fromJson({'num': '1'}, itemKey: 'gift').data.img, '');
    final wrong = ReceivedItemModel.fromJson({'num': 5, 'gift': 'oops'}, itemKey: 'gift');
    expect(wrong.data.name, '');
    expect(wrong.num, isA<String>());
  });
}
