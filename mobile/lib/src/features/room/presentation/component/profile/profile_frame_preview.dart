import 'package:general/src/components/utd_stream/catalog_lookup.dart';

/// A profile frame being previewed from the store or the bag, not worn yet.
class ProfileFramePreview {
  const ProfileFramePreview({
    required this.image,
    required this.imageType,
    this.isHalf = false,
    this.id = '-1',
  });

  final String image;
  final String imageType;

  /// A half frame leaves the card body visible instead of covering it.
  final bool isHalf;
  final String id;

  /// The previewed [image] looked up in the cached profile-frame list for its
  /// half-frame flag and id; an item the cache does not hold is a full frame.
  factory ProfileFramePreview.forItem({
    required String image,
    required String imageType,
  }) {
    final frame = CatalogLookup.findByImage('profile_frame', image);
    if (frame != null) {
      return ProfileFramePreview(
        image: image,
        imageType: imageType.isEmpty ? frame.imageType : imageType,
        isHalf: frame.isHalf,
        id: '${frame.id}',
      );
    }
    return ProfileFramePreview(image: image, imageType: imageType);
  }
}
