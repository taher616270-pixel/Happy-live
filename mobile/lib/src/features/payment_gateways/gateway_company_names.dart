/// The companies behind the gateways the lists know by `type`. A company writes its name one way for everybody, so a name here is drawn as
/// it is, in every language: it is not a text of the app, and it is not a key of the translation system (a translator would only damage it).
abstract final class GatewayCompanyNames {
  /// Server gateway type -> the company's name.
  static const Map<String, String> byType = {
    'strip': 'Stripe',
    'google_pay': 'Google Play',
    'opay': 'OPay',
    'paypal': 'PayPal',
    'nowpayments': 'NowPayments',
    'codapay': 'Codapay',
    'cash_free': 'Cashfree',
  };

  /// What a gateway row is headed with: the company's name for a type the feature knows, otherwise the type as the server sent it
  /// (data, not a text of the app, so nothing translates it either).
  static String heading(String? type) => byType[type] ?? type ?? '';
}
