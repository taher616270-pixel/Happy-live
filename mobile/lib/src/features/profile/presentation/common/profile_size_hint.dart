import 'package:general/src/core/index.dart';
import 'package:general/src/features/profile/presentation/common/profile_image_sizes.dart';
import 'package:general/src/features/profile/profile_strings.dart';

/// The one line of the upload sheets that says which size to pick.
abstract final class ProfileSizeHint {
  static String cover() => ProfileStrings.preferredCoverSize.tr(
    namedArgs: {
      'width': '${ProfileImageSizes.coverWidth}',
      'height': '${ProfileImageSizes.coverHeight}',
    },
  );

  static String avatar() => ProfileStrings.preferredAvatarSize.tr(
    namedArgs: {
      'width': '${ProfileImageSizes.avatarSide}',
      'height': '${ProfileImageSizes.avatarSide}',
    },
  );
}
