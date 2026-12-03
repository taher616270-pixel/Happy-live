import 'package:general/src/core/base/user_fields.dart';
import 'package:general/src/core/entities/my_data_entity.dart';

/// The id of the avatar frame the user wears.
const frameIdField = UserField<int>('frame_id', UserParsers.integer);

extension MomentMyDataFields on MyDataEntity {
  int get frameId => frameIdField.of(extras) ?? 0;
}
