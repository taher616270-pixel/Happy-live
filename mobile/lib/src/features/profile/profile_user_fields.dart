import 'package:general/src/core/base/user_fields.dart';
import 'package:general/src/core/entities/my_data_entity.dart';
import 'package:general/src/core/entities/user_entity.dart';
import 'package:general/src/features/profile/data/model/multi_images_model.dart';
import 'package:general/src/features/profile/domain/entities/multi_images_entity.dart';

/// `last_active_hidden`: the user chose not to show when they were last online.
const lastActiveHiddenField = UserField<bool>('last_active_hidden', UserParsers.truthy);

/// `multi_images`: the extra photos on the user's profile.
final multiImagesField = UserField<List<MultiImagesEntity>>(
  'multi_images',
  (raw) => raw is List ? [for (final e in raw) if (e is Map<String, dynamic>) MultiImagesModel.fromJson(e)] : null,
);

extension ProfileMyDataFields on MyDataEntity {
  List<MultiImagesEntity>? get multiImages => multiImagesField.of(extras);
}

extension ProfileUserFields on UserEntity {
  List<MultiImagesEntity>? get images => multiImagesField.of(extras);

  bool get lastActiveHidden => lastActiveHiddenField.of(extras) ?? false;
}
