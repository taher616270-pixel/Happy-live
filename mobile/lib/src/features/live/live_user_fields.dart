import 'package:general/src/core/base/user_fields.dart';
import 'package:general/src/core/entities/my_data_entity.dart';
import 'package:general/src/core/utils/methods.dart';

const introField = UserField<String>('intro', UserParsers.text);
const introIdField = UserField<int>('intro_id', UserParsers.integer);
const introTypeField = UserField<String>('intro_type', UserParsers.text);
final myStoreField =
    UserField<({int coins, String coinsNew})>.map('my_store', _coinFigures);

/// The two coin figures of the `my_store` object in the user's answer.
({int coins, String coinsNew}) _coinFigures(Map<String, dynamic> object) => (
      coins: parseValue<int>(object['coins'], 0),
      coinsNew: parseValue<String>(object['coins_new'], '0'),
    );

extension LiveMyDataFields on MyDataEntity {
  String get intro => introField.of(extras) ?? '';
  int get introId => introIdField.of(extras) ?? 0;
  String get introType => introTypeField.of(extras) ?? '';
  ({int coins, String coinsNew})? get myStore => myStoreField.of(extras);
}
