/// Texts owned by this component (moved out of the base constants).
abstract final class WordFilterStrings {
  /// A typed message (the room or the live chat box).
  static const String messageHasForbiddenWord = "Your message was not sent: \"{word}\" is not allowed.";

  /// Any other text: said when the screen does not say which field it is.
  static const String textHasForbiddenWord = "\"{word}\" is not allowed here. Please change it and try again.";
  static const String nameHasForbiddenWord = "The name has a word that is not allowed: \"{word}\". Please change it.";
  static const String commentHasForbiddenWord = "Your comment was not posted: \"{word}\" is not allowed.";
  static const String reelHasForbiddenWord = "Your reel was not posted: \"{word}\" is not allowed in its caption.";
  static const String momentHasForbiddenWord = "Your moment was not posted: \"{word}\" is not allowed.";
}
