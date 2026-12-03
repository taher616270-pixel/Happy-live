
/// Strings owned by the wallet feature (moved out of the base constants).
abstract final class WalletStrings {
  static const String record = "Record";
  static const String coins = "My Coins";
  static const String recharge = "Recharge";
  /// The base of the plural forms of the currency's name (`Coin unit.zero|one|two|few|many|other`): the language's rules pick the form.
  static const String coinUnit = 'Coin unit';
  static const String coinsWord = 'Wallet coins';
  static const String spendConfirmTitle = 'Confirm purchase';
  static const String spendPrice = 'Price';
  static const String spendYourBalance = 'Your balance';
  static const String spendBalanceAfter = 'Balance after purchase';
  static const String spendNotEnoughCoins = 'Not enough coins';
  static const String spendYouNeedMore = 'You need {amount} more coins';
  static const String spendPriceSetByServer =
      'The price is confirmed by the server when you buy';
  static const String spendBalanceUnavailable =
      'Your balance could not be read now. The server will check it';
  static const String wallet = "Wallet";
  static const String coinsRecord = "Coins record";
  static const String noRecordsNowTitle = "No Records Now";
  static const String noRecordsNowSubTitle = "No Records Now. Try again later";
  static const String free = 'Free';
  static const String operationNumber = "Operation Number";
  static const String operationFailed = "Operation Failed";
  static const String paymentPending =
      "Payment is pending. Your transaction is temporarily on hold.";
  static const String orderIdWithValue = "Order ID: {id}";
}
