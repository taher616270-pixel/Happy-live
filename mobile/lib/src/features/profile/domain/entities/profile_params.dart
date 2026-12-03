import 'dart:io';
import 'package:general/src/core/index.dart';

/// Route arguments owned by the profile feature.

class ReplaceCoverImageParametersUC extends Equatable {
  final int? previousImageId;
  final File? newImage;

  const ReplaceCoverImageParametersUC({
    this.previousImageId,
    this.newImage,
  });

  @override
  List<Object?> get props => [previousImageId, newImage];
}

/// What the sign-up screen and the edit screens post to `profile/update` (the profile owns that call).
class ProfileInfoParams extends Equatable {
  final String? bio;
  final String? name;
  final File? image;
  final int? gender;
  final String? email;

  /// Extra form fields and files a feature adds to the profile update.
  final Map<String, String> extraFields;
  final List<MapEntry<String, File>> extraFiles;

  const ProfileInfoParams({
    this.bio,
    this.gender,
    this.image,
    this.name,
    this.email,
    this.extraFields = const {},
    this.extraFiles = const [],
  });

  @override
  List<Object?> get props => [
        name,
        image,
        gender,
        email,
        bio,
        extraFields,
        extraFiles,
      ];
}
