/// The place whose entries answer "may this user do X": an entry's data `key`
/// is the capability asked about, its data `allows` is a `bool Function(UserExtras)`.
const String userCapabilityPlace = 'user.capability';

/// Capability: the user may set an animated picture (gif) as their avatar.
const String animatedImageUploadCapability = 'image.upload_animated';
