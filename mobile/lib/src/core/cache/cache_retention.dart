/// How long and how much the phone keeps of what it downloads: the one place these numbers live. A cache or a feature that needs one
/// reads it here and never writes its own.
///
/// Whatever the panel uploads (coin, icons, frames, gifts, banners, event art: `files/`, `images/`) has no age: every upload gets a new
/// file name, so a changed asset is a new key, and the old one leaves when the size limit needs the room (coldest first).
abstract final class CacheRetention {
  const CacheRetention._();

  /// A status is gone from the server after a day, so it leaves the phone after a day.
  static const Duration storyAge = Duration(hours: 24);

  /// A picture of a person (avatar, cover) that nobody asked about stays four days after it was last used.
  static const Duration pictureAge = Duration(days: 4);

  /// What the feeds show (clips and pictures people post) stays three days after it was last used.
  static const Duration feedAge = Duration(days: 3);

  /// What all the downloaded video may take on the phone, coldest first out.
  static const int videoBytes = 300 * 1024 * 1024;

  /// What all the downloaded pictures may take, coldest first out.
  static const int imageBytes = 150 * 1024 * 1024;
}
