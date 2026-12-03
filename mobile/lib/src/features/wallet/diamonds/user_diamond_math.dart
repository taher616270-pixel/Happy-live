/// Why the typed amount cannot be converted yet (the field shows the message; the button stays off).
enum UserDiamondIssue { empty, belowMinimum, overBalance }

/// The exchange arithmetic of the user diamond, the same the server does: whole coins, `floor(amount / rate)`, and only the diamonds
/// those coins cost leave the balance (the rest stays). Pure, so the preview never disagrees with the server.
abstract final class UserDiamondMath {
  /// Coins an [amount] of diamonds buys at [rate] diamonds per coin.
  static int coinsFor(int amount, int rate) => rate < 1 || amount < 1 ? 0 : amount ~/ rate;

  /// The diamonds taken for [amount]: the coins' cost, never more than was typed.
  static int costFor(int amount, int rate) => coinsFor(amount, rate) * rate;

  /// The largest amount at most [balance] that is a whole number of coins (the "All" button).
  static int maxConvertible(int balance, int rate) => rate < 1 || balance < rate ? 0 : (balance ~/ rate) * rate;

  /// null when [amount] can be sent; the smallest amount is one coin (= [rate] diamonds).
  static UserDiamondIssue? issue({required int? amount, required int balance, required int rate}) {
    if (amount == null || amount < 1) return UserDiamondIssue.empty;
    if (amount > balance) return UserDiamondIssue.overBalance;
    if (amount < rate) return UserDiamondIssue.belowMinimum;
    return null;
  }
}
