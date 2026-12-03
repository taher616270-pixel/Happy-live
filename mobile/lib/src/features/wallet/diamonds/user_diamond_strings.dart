/// Translation keys of the user diamond tab (the texts are the server's translations of the wallet; the English words are the keys).
abstract final class UserDiamondStrings {
  static const String tab = 'Diamonds';
  static const String balanceTitle = 'Diamond balance';
  static const String rateLine = 'Every {diamonds} = 1 coin';
  static const String convertTitle = 'Convert diamonds to coins';
  static const String amountLabel = 'Diamonds amount';
  static const String all = 'All';
  static const String youWillGet = 'You will get';
  static const String minimum = 'Minimum {diamonds}';
  static const String notEnough = 'Not enough diamonds';
  static const String willDeduct = '{diamonds} will be deducted';
  static const String enterAmount = 'Enter the amount of diamonds';
  static const String noDiamonds = 'No diamonds to convert';
  static const String youWillGetCoins = 'You will get {coins} coins';
  static const String convert = 'Convert';
  static const String confirmTitle = 'Confirm conversion';
  static const String confirmBody = '{diamonds} will be deducted and {coins} added to your balance. The conversion cannot be undone.';
  static const String unavailable = 'Conversion is not available right now';
  static const String historyTitle = 'Conversions history';
  static const String historyEmpty = 'No conversions yet';
  static const String historyRow = 'Converted {diamonds}';
  static const String historyCoins = '+{coins} coins';
  static const String done = 'Converted {diamonds} into {coins} coins';
  static const String priceChanged = 'The conversion price changed, check the amount';
  static const String failed = 'The conversion failed, try again';
  static const String retry = 'Try again';

  /// The base of the plural forms of the diamond's name (`Diamond unit.zero|one|two|few|many|other`).
  static const String unit = 'Diamond unit';
  static const String unitWord = 'Wallet diamonds';
}
