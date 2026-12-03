/// The sizes the profile asks for at upload. They are fixed (not read from the device), so every user is told the same.
abstract final class ProfileImageSizes {
  /// The header is the screen width and this part of the screen height.
  static const double headerHeightFactor = 0.38;

  /// The band at the bottom of the header the cover's page dots take (a 5 dot and 8 above and below it): the identity block ends above it.
  static const double coverDotsBand = 21;

  static const int coverWidth = 1080;
  static const int coverHeight = 890;

  /// The profile picture is square, the avatar is drawn round from it.
  static const int avatarSide = 512;
}
