/// A figure of the invitation screens, as the server holds it. The commission rate is a decimal (the panel field takes 2.5) and so is the
/// rate booked on each charge (a DECIMAL column, which the driver hands over as the string "2.50"), while a config value arrives as a number
/// (2.5): all of them read as the number they hold, and a rate is printed with its decimals (2.5% is 2.5%, not 3%) and without the zeros after
/// the point (10.00 is 10).
abstract final class InvitationNumber {
  /// The number in [value] (a number, or the text of one); 0 when it holds none.
  static num read(Object? value) => value is num ? value : num.tryParse('$value'.trim()) ?? 0;

  /// [value] as the person reads it: a whole number without a point, any other with the digits the server sent.
  static String text(num value) => value == value.truncate() ? value.truncate().toString() : value.toString();
}
