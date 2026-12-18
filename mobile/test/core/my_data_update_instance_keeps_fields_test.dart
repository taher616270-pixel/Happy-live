
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/model/my_data_model.dart';

/// `MyDataModel.updateInstance` changes a few fields of the signed-in user in
/// place. Every field it was not asked to change must survive it: the profile
/// "Views" count read 0 after any update because the rebuilt singleton lost
/// `total_views`.
void main() {
  tearDown(() => MyDataModel.getInstance().clearInstance());

  test('an update keeps the fields it was not given', () {
    MyDataModel.fromJson(const {
      'id': 7,
      'name': 'Old',
      'total_views': 42,
      'x_count': 3,
    });
    MyDataModel.updateInstance(name: 'New');
    final me = MyDataModel.getInstance();
    expect(me.name, 'New');
    expect(me.extras.integer('total_views'), 42);
    expect(me.extras.integer('x_count'), 3);
  });
}
