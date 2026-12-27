
/// Strings owned by the levels feature. Every key is the English text and is unique to this feature (another feature that says "Wealth"
/// or "Charm" shares those words with this one, so the tabs and the card titles here have their own phrases). A number never joins a
/// text by `+`: the text carries it as `{level}` / `{exp}` and the language puts it where its grammar wants it.
abstract final class LevelsStrings {
  static const String noLevels = "no available levels";
  static const String noLevelsMsg =
      "We couldn't find any levels. Please try again later.";

  /// The title of the levels page and of the classic profile menu row.
  static const String myLevel = "Level";

  /// The title of the levels row in the other profile menu skin.
  static const String grade = "Grade";

  /// "Level 3": the two ends of the bar and the bar of the gift sheet.
  static const String levelLabel = "Level {level}";

  /// The level chip of the identity row: a short Latin mark with the number, the same in every language.
  static const String levelChip = "Lv.{level}";

  /// The title of each card: the ladder and the level the user holds on it.
  static const String wealthCardTitle = "Wealth level {level}";
  static const String charmCardTitle = "Charm level {level}";
  static const String chargeCardTitle = "Charge level {level}";

  /// The gift sheet's bar: what is left to the next level.
  static const String needToUpgrade =
      "You still need {exp} experience to reach level {level}";
  static const String nextlevel = 'Next Level Experience';
  static const String currentExperienceLevel = 'Current Experience';
  static const String icLevel = 'Level icons';
  static const String wealthDescription = "Wealth level description";
  static const String charmDescription = "Charm level description";
  static const String wealthDescriptionBody =
      "Sending gifts raises your wealth experience. As your level upgrade, the color of your level icon will change accordingly.";
  static const String charmDescriptionBody =
      "Receiving gifts raises your charm experience. As your level upgrade, the color of your level icon will change accordingly.";
  static const String chargeDescription = "Charge level description";
  static const String chargeDescriptionBody =
      "Charging coins raises your charge experience. As your level upgrade, the color of your level icon will change accordingly.";

  /// The tabs of the page.
  static const String wealth = "Wealth level";
  static const String charm = "Charm level";
  static const String charge = "Charge level";
  static const String theLevel = "Level";
}
